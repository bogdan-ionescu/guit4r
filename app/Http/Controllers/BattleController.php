<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BattleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => [Rule::in([Battle::PENDING, Battle::DECLINED, Battle::IN_PROGRESS, Battle::VOTING, Battle::CONCLUDED])],
        ]);
        $time = now();
        $query = Battle::query();

        if (isset($filters['status'])) {
            $query->withStatus($filters['status'], $time);
        }

        $battles = $query->latest('id')->get()->map(fn (Battle $battle) => [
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

    public function show(Battle $battle): JsonResponse
    {
        // A later upload cannot change the turn history in this response.
        $battle = Battle::whereKey($battle->id)->with(['challenger', 'challenged'])->withCount('submissions')->firstOrFail();
        $submissions = $battle->submissions()->where('turn', '<=', $battle->submissions_count)->orderBy('turn')->get();
        $summary = $this->summary($battle);
        $nextTurn = $summary['status'] === Battle::IN_PROGRESS
            ? $battle->turnDetails($battle->submissions_count + 1)
            : null;
        $result = $summary['status'] === Battle::CONCLUDED
            ? Battle::whereKey($battle->id)->withResultTotals()->firstOrFail()->result()
            : null;

        return response()->json(['data' => $summary + [
            'participants' => [
                'challenger' => $this->credit($battle->challenger),
                'challenged' => $this->credit($battle->challenged),
            ],
            'submissions' => $submissions->map->publicData(),
            'next_turn' => $nextTurn,
            'result' => $result,
        ]]);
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
