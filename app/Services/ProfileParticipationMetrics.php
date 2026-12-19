<?php

namespace App\Services;

use App\Models\Battle;
use App\Models\BattleSubmission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProfileParticipationMetrics
{
    private const RESPONSIVENESS_WINDOW = 10;

    /** @return array<string, array{percentage: int|null, completed: int, total: int, outstanding: int}> */
    public function calculate(User $guitarist): array
    {
        return $this->calculateForMembers(collect([$guitarist]))[$guitarist->id];
    }

    /**
     * Calculate member metrics in a fixed number of queries so directory sorting does not
     * issue a separate set of metric queries for every member.
     *
     * @param  Collection<int, User>  $guitarists
     * @return array<int, array<string, array{percentage: int|null, completed: int, total: int, outstanding: int}>>
     */
    public function calculateForMembers(Collection $guitarists): array
    {
        $ids = $guitarists->map(fn (User $guitarist) => $guitarist->id)->all();
        $metrics = [];
        foreach ($ids as $id) {
            $metrics[$id] = [
                'challenge_responsiveness' => ['percentage' => null, 'completed' => 0, 'total' => 0, 'outstanding' => 0],
                'battle_responsiveness' => ['percentage' => null, 'completed' => 0, 'total' => 0, 'outstanding' => 0],
                'voting_participation' => ['percentage' => null, 'completed' => 0, 'total' => 0, 'outstanding' => 0],
            ];
        }

        if ($ids === []) {
            return $metrics;
        }

        $decided = Battle::query()
            ->selectRaw('challenged_id, COUNT(*) as action_count')
            ->whereIn('challenged_id', $ids)
            ->where('status', '<>', Battle::PENDING)
            ->groupBy('challenged_id')
            ->pluck('action_count', 'challenged_id');
        $pending = Battle::query()
            ->selectRaw('challenged_id, COUNT(*) as action_count')
            ->whereIn('challenged_id', $ids)
            ->where('status', Battle::PENDING)
            ->groupBy('challenged_id')
            ->pluck('action_count', 'challenged_id');

        $takes = BattleSubmission::query()
            ->selectRaw('guitarist_id, COUNT(*) as action_count')
            ->whereIn('guitarist_id', $ids)
            ->groupBy('guitarist_id')
            ->pluck('action_count', 'guitarist_id');

        $outstandingTakes = [];
        Battle::query()
            ->where('status', Battle::IN_PROGRESS)
            ->where(fn (Builder $query) => $query
                ->whereIn('challenger_id', $ids)
                ->orWhereIn('challenged_id', $ids))
            ->withCount('submissions')
            ->get(['id', 'challenger_id', 'challenged_id'])
            ->each(function (Battle $battle) use (&$outstandingTakes): void {
                if ($battle->submissions_count >= 4) {
                    return;
                }

                $nextPlayer = $battle->turnDetails($battle->submissions_count + 1)['guitarist_id'];
                $outstandingTakes[$nextPlayer] = ($outstandingTakes[$nextPlayer] ?? 0) + 1;
            });

        $now = now();
        $voting = DB::table('users as eligible_member')
            ->leftJoin('invitations as redeemed_invitation', function (JoinClause $join): void {
                $join->on('redeemed_invitation.redeemed_by_id', '=', 'eligible_member.id')
                    ->whereNotNull('redeemed_invitation.redeemed_at');
            })
            ->join('battles as voting_battle', function (JoinClause $join): void {
                $join->where('voting_battle.status', '=', Battle::VOTING)
                    ->whereNotNull('voting_battle.voting_ends_at')
                    ->whereColumn('voting_battle.challenger_id', '<>', 'eligible_member.id')
                    ->whereColumn('voting_battle.challenged_id', '<>', 'eligible_member.id')
                    ->whereRaw('voting_battle.voting_ends_at > COALESCE(redeemed_invitation.redeemed_at, eligible_member.created_at)');
            })
            ->leftJoin('battle_ballots as submitted_ballot', function (JoinClause $join): void {
                $join->on('submitted_ballot.battle_id', '=', 'voting_battle.id')
                    ->on('submitted_ballot.voter_id', '=', 'eligible_member.id');
            })
            ->whereIn('eligible_member.id', $ids)
            ->selectRaw('eligible_member.id as member_id, COUNT(voting_battle.id) as total, SUM(CASE WHEN submitted_ballot.id IS NOT NULL THEN 1 ELSE 0 END) as completed, SUM(CASE WHEN submitted_ballot.id IS NULL AND voting_battle.voting_ends_at > ? THEN 1 ELSE 0 END) as outstanding', [$now])
            ->groupBy('eligible_member.id')
            ->get()
            ->keyBy('member_id');

        foreach ($guitarists as $guitarist) {
            $id = $guitarist->id;
            $decidedCount = min((int) ($decided[$id] ?? 0), self::RESPONSIVENESS_WINDOW);
            $pendingCount = (int) ($pending[$id] ?? 0);
            $takeCount = min((int) ($takes[$id] ?? 0), self::RESPONSIVENESS_WINDOW);
            $outstandingTakeCount = (int) ($outstandingTakes[$id] ?? 0);
            $votingActions = $guitarist->isActiveGuitarist() ? $voting->get($id) : null;

            $metrics[$id] = [
                'challenge_responsiveness' => $this->metric($decidedCount, $decidedCount + $pendingCount, $pendingCount),
                'battle_responsiveness' => $this->metric($takeCount, $takeCount + $outstandingTakeCount, $outstandingTakeCount),
                'voting_participation' => $this->metric(
                    (int) ($votingActions->completed ?? 0),
                    (int) ($votingActions->total ?? 0),
                    (int) ($votingActions->outstanding ?? 0),
                ),
            ];
        }

        return $metrics;
    }

    /** @return array{percentage: int|null, completed: int, total: int, outstanding: int} */
    private function metric(int $completed, int $total, int $outstanding): array
    {
        return [
            'percentage' => $total > 0 ? (int) round($completed / $total * 100) : null,
            'completed' => $completed,
            'total' => $total,
            'outstanding' => $outstanding,
        ];
    }
}
