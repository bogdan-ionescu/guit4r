<?php

namespace App\Services;

use App\Models\Battle;
use App\Models\BattleBallot;

/**
 * Rebuilds the leaderboard from concluded battle history on every call. Battle
 * voting deadlines provide the stable historical ordering, so recalculation is
 * deterministic and does not depend on when a request happens to run.
 */
class GuitaristRatings
{
    private const SCALE = 173.7178;

    private const TAU = 0.5;

    private const EPSILON = 0.000001;

    private const INITIAL_RATING = 1500.0;

    private const INITIAL_DEVIATION = 350.0;

    private const INITIAL_VOLATILITY = 0.06;

    /**
     * @return array<int, array{rank: int|null, glicko_rating: float|null, overall: float|null, skills: array<string, float|null>, scored_battles: int}>
     */
    public function calculate(): array
    {
        $now = now();
        $battles = Battle::query()
            ->where(fn ($query) => $query
                ->where('status', Battle::CONCLUDED)
                ->orWhere(fn ($voting) => $voting
                    ->where('status', Battle::VOTING)
                    ->whereNotNull('voting_ends_at')
                    ->where('voting_ends_at', '<=', $now)))
            ->with('ballots')
            ->withResultTotals()
            ->orderByRaw('COALESCE(voting_ends_at, updated_at) asc')
            ->orderBy('id')
            ->get();

        $ratings = [];
        $firstScoredPeriod = [];
        $scoredBattles = [];
        $skillTotals = [];
        $skillCounts = [];
        $battlesByPeriod = [];

        foreach ($battles as $battle) {
            $result = $battle->result();
            if ($result['outcome'] === 'no_votes') {
                continue;
            }

            $endedAt = $battle->voting_ends_at ?? $battle->updated_at;
            $period = $endedAt->format('o-W');
            $battlesByPeriod[$period][] = [$battle, $result];

            foreach ([$battle->challenger_id, $battle->challenged_id] as $memberId) {
                $ratings[$memberId] ??= [
                    'rating' => self::INITIAL_RATING,
                    'deviation' => self::INITIAL_DEVIATION,
                    'volatility' => self::INITIAL_VOLATILITY,
                ];
                $firstScoredPeriod[$memberId] ??= $period;
                $scoredBattles[$memberId] = ($scoredBattles[$memberId] ?? 0) + 1;
            }

            foreach ($battle->ballots as $ballot) {
                foreach (BattleBallot::SKILLS as $skill) {
                    foreach ([$battle->challenger_id, $battle->challenged_id] as $memberId) {
                        $mark = $ballot->skills[$skill][$memberId] ?? null;
                        if (! is_numeric($mark) || $mark < 1 || $mark > 5) {
                            continue;
                        }

                        $skillTotals[$memberId][$skill] = ($skillTotals[$memberId][$skill] ?? 0) + (float) $mark;
                        $skillCounts[$memberId][$skill] = ($skillCounts[$memberId][$skill] ?? 0) + 1;
                    }
                }
            }
        }

        foreach ($battlesByPeriod as $periodBattles) {
            $opponentsByMember = [];
            foreach ($periodBattles as [$battle, $result]) {
                $challengerScore = match ($result['outcome']) {
                    'draw' => 0.5,
                    default => $result['winner_id'] === $battle->challenger_id ? 1.0 : 0.0,
                };
                $opponentsByMember[$battle->challenger_id][] = [$battle->challenged_id, $challengerScore];
                $opponentsByMember[$battle->challenged_id][] = [$battle->challenger_id, 1.0 - $challengerScore];
            }

            $updates = [];
            foreach ($ratings as $memberId => $state) {
                if ($firstScoredPeriod[$memberId] > $period) {
                    $updates[$memberId] = $state;

                    continue;
                }
                $updates[$memberId] = isset($opponentsByMember[$memberId])
                    ? $this->update($state, $opponentsByMember[$memberId], $ratings)
                    : $this->idlePeriod($state);
            }
            $ratings = $updates;
        }

        uasort($ratings, fn (array $left, array $right): int => $right['rating'] <=> $left['rating']);
        $positions = [];
        $previousRating = null;
        $rank = 0;
        $index = 0;
        foreach ($ratings as $memberId => $state) {
            $index++;
            if ($previousRating === null || abs($state['rating'] - $previousRating) > self::EPSILON) {
                $rank = $index;
            }
            $positions[$memberId] = $rank;
            $previousRating = $state['rating'];
        }

        $memberIds = array_unique([...array_keys($ratings), ...array_keys($scoredBattles)]);
        $result = [];
        foreach ($memberIds as $memberId) {
            $skills = [];
            $rawSkills = [];
            foreach (BattleBallot::SKILLS as $skill) {
                $count = $skillCounts[$memberId][$skill] ?? 0;
                $rawSkills[$skill] = $count > 0 ? $skillTotals[$memberId][$skill] / $count : null;
                $skills[$skill] = $rawSkills[$skill] === null ? null : round($rawSkills[$skill], 2);
            }
            $overall = collect($rawSkills)->contains(fn ($rating) => $rating === null)
                ? null
                : collect($rawSkills)->avg();

            $result[$memberId] = [
                'rank' => $positions[$memberId] ?? null,
                'glicko_rating' => isset($ratings[$memberId]) ? round($ratings[$memberId]['rating'], 2) : null,
                'overall' => $overall === null ? null : round($overall, 2),
                'skills' => $skills,
                'scored_battles' => $scoredBattles[$memberId] ?? 0,
            ];
        }

        return $result;
    }

    /** @param array{rating: float, deviation: float, volatility: float} $state
     * @param  array<int, array{0: int, 1: float}>  $opponents
     * @param  array<int, array{rating: float, deviation: float, volatility: float}>  $ratings
     * @return array{rating: float, deviation: float, volatility: float}
     */
    private function update(array $state, array $opponents, array $ratings): array
    {
        $mu = ($state['rating'] - self::INITIAL_RATING) / self::SCALE;
        $phi = $state['deviation'] / self::SCALE;
        $varianceTerm = 0.0;
        $scoreTerm = 0.0;

        foreach ($opponents as [$opponentId, $score]) {
            $opponent = $ratings[$opponentId];
            $opponentMu = ($opponent['rating'] - self::INITIAL_RATING) / self::SCALE;
            $opponentPhi = $opponent['deviation'] / self::SCALE;
            $g = $this->g($opponentPhi);
            $expected = 1 / (1 + exp(-$g * ($mu - $opponentMu)));
            $varianceTerm += $g ** 2 * $expected * (1 - $expected);
            $scoreTerm += $g * ($score - $expected);
        }

        if ($varianceTerm <= 0) {
            return $state;
        }

        $variance = 1 / $varianceTerm;
        $delta = $variance * $scoreTerm;
        $volatility = $this->newVolatility($phi, $state['volatility'], $variance, $delta);
        $phiStar = sqrt($phi ** 2 + $volatility ** 2);
        $newPhi = 1 / sqrt(1 / $phiStar ** 2 + 1 / $variance);
        $newMu = $mu + $newPhi ** 2 * $scoreTerm;

        return [
            'rating' => self::SCALE * $newMu + self::INITIAL_RATING,
            'deviation' => self::SCALE * $newPhi,
            'volatility' => $volatility,
        ];
    }

    /** @param array{rating: float, deviation: float, volatility: float} $state
     * @return array{rating: float, deviation: float, volatility: float}
     */
    private function idlePeriod(array $state): array
    {
        $state['deviation'] = min(self::INITIAL_DEVIATION, sqrt($state['deviation'] ** 2 + (self::SCALE * $state['volatility']) ** 2));

        return $state;
    }

    private function g(float $phi): float
    {
        return 1 / sqrt(1 + 3 * $phi ** 2 / M_PI ** 2);
    }

    private function newVolatility(float $phi, float $sigma, float $variance, float $delta): float
    {
        $a = log($sigma ** 2);
        $tauSquared = self::TAU ** 2;
        $f = fn (float $x): float => exp($x) * ($delta ** 2 - $phi ** 2 - $variance - exp($x))
            / (2 * ($phi ** 2 + $variance + exp($x)) ** 2) - ($x - $a) / $tauSquared;
        $left = $a;

        if ($delta ** 2 > $phi ** 2 + $variance) {
            $right = log($delta ** 2 - $phi ** 2 - $variance);
        } else {
            $step = 1;
            while ($f($a - $step * self::TAU) < 0 && $step < 100) {
                $step++;
            }
            $right = $a - $step * self::TAU;
        }

        $fLeft = $f($left);
        $fRight = $f($right);
        for ($iteration = 0; $iteration < 100 && abs($right - $left) > self::EPSILON; $iteration++) {
            $middle = $left + ($left - $right) * $fLeft / ($fRight - $fLeft);
            $fMiddle = $f($middle);
            if ($fMiddle * $fRight <= 0) {
                $left = $right;
                $fLeft = $fRight;
            } else {
                $fLeft *= 0.5;
            }
            $right = $middle;
            $fRight = $fMiddle;
        }

        return exp($left / 2);
    }
}
