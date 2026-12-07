<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\BattleBallot;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BattleController extends Controller
{
    public function index(Request $request): JsonResponse|View
    {
        $html = $request->prefers(['application/json', 'text/html']) === 'text/html';
        $filters = $request->validate([
            'status' => $html
                ? ['nullable', Rule::in(array_keys(Battle::STATUS_LABELS))]
                : [Rule::in(array_keys(Battle::STATUS_LABELS))],
        ]);
        $time = now();
        $query = Battle::query();

        if (isset($filters['status'])) {
            $query->withStatus($filters['status'], $time);
        }

        $query->latest('id');

        if ($html) {
            return view('battles.index', [
                'battles' => $query->with(['challenger', 'challenged'])->paginate(20)->withQueryString(),
                'statuses' => Battle::STATUS_LABELS,
                'status' => $filters['status'] ?? '',
                'time' => $time,
            ]);
        }

        $battles = $query->get()->map(fn (Battle $battle) => [
            'id' => $battle->id,
            'status' => $battle->statusAt($time),
        ]);

        return response()->json(['data' => $battles]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['opponent_username' => ['required', 'string']]);
        $challenger = $request->user();
        $challenged = User::where('username', $data['opponent_username'])->first();

        if (! $challenged || $challenged->is($challenger)) {
            throw ValidationException::withMessages([
                'opponent_username' => 'Choose another guitarist with a public profile.',
            ]);
        }

        $battle = Battle::create([
            'challenger_id' => $challenger->id,
            'challenged_id' => $challenged->id,
            'status' => Battle::PENDING,
        ]);

        return response()->json(['data' => $this->summary($battle)], 201);
    }

    public function show(Request $request, Battle $battle): JsonResponse|View
    {
        // A later upload cannot change the turn history in this response.
        $battle = Battle::whereKey($battle->id)->with(['challenger', 'challenged'])->withCount('submissions')->firstOrFail();
        $submissions = $battle->submissions()->where('turn', '<=', $battle->submissions_count)->orderBy('turn')->get();
        $summary = $this->summary($battle);
        $nextTurn = $summary['status'] === Battle::IN_PROGRESS
            ? $battle->turnDetails($battle->submissions_count + 1)
            : null;
        $data = $summary + [
            'participants' => [
                'challenger' => $this->credit($battle->challenger),
                'challenged' => $this->credit($battle->challenged),
            ],
            'submissions' => $submissions->map->publicData(),
            'next_turn' => $nextTurn,
            'result' => null,
        ];

        if ($summary['status'] === Battle::CONCLUDED) {
            $battle->load(['ballots' => fn ($query) => $query->with('voter:id,username')->orderBy('id')]);
            $data['result'] = $battle->result();
            $data['scorecards'] = $battle->ballots->map(fn (BattleBallot $ballot) => [
                'voter' => ['username' => $ballot->voter->username],
                'skills' => $ballot->skills,
                'totals' => [
                    $battle->challenger_id => (int) $ballot->challenger_points,
                    $battle->challenged_id => (int) $ballot->challenged_points,
                ],
            ])->all();
        }

        if ($request->prefers(['application/json', 'text/html']) === 'text/html') {
            $viewer = $request->user();
            $canVote = $summary['status'] === Battle::VOTING
                && filled($viewer?->username)
                && ! $battle->hasParticipant($viewer->id);

            return view('battles.show', [
                'battle' => $battle,
                'data' => $data,
                'comments' => $battle->comments()->with('author')->orderBy('id')->get(),
                'names' => [
                    $battle->challenger_id => '@'.$battle->challenger->username,
                    $battle->challenged_id => '@'.$battle->challenged->username,
                ],
                'canVote' => $canVote,
                'hasVoted' => $canVote && $battle->ballots()->where('voter_id', $viewer->id)->exists(),
                'skills' => BattleBallot::SKILLS,
            ]);
        }

        return response()->json(['data' => $data]);
    }

    public function accept(Request $request, Battle $battle): JsonResponse
    {
        return $this->decide($request, $battle, Battle::IN_PROGRESS);
    }

    public function decline(Request $request, Battle $battle): JsonResponse
    {
        return $this->decide($request, $battle, Battle::DECLINED);
    }

    private function decide(Request $request, Battle $battle, string $status): JsonResponse
    {
        abort_unless($request->user()->id === $battle->challenged_id, 403);

        $changed = Battle::whereKey($battle->id)
            ->where('status', Battle::PENDING)
            ->update(['status' => $status]);

        abort_unless($changed, 409, 'The challenge has already been answered.');

        $battle->status = $status;

        return response()->json(['data' => $this->summary($battle)]);
    }

    private function credit(User $guitarist): array
    {
        return [
            'username' => $guitarist->username,
            'profile_url' => $guitarist->trashed()
                ? null
                : route('guitarists.show', $guitarist->username, absolute: false),
        ];
    }

    private function summary(Battle $battle): array
    {
        return ['id' => $battle->id, 'status' => $battle->statusAt(now())];
    }
}
