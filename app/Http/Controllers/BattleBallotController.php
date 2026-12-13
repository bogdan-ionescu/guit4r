<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\BattleBallot;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PostHog\Laravel\Facades\PostHog;

class BattleBallotController extends Controller
{
    public function index(Request $request, Battle $battle): JsonResponse|View
    {
        $status = $battle->statusAt(now());
        abort_unless($status === Battle::CONCLUDED, 404);

        $scorecards = $battle->ballots()
            ->with('voter:id,username')
            ->orderBy('id')
            ->get()
            ->map(fn (BattleBallot $ballot) => [
                'voter' => ['username' => $ballot->voter->username],
                'skills' => $ballot->skills,
                'totals' => [
                    $battle->challenger_id => (int) $ballot->challenger_points,
                    $battle->challenged_id => (int) $ballot->challenged_points,
                ],
            ]);

        if ($request->prefers(['application/json', 'text/html']) === 'text/html') {
            $battle->load(['challenger', 'challenged']);
            $scoredSkills = $scorecards->flatMap(fn (array $card) => array_keys($card['skills']))->unique();
            $skills = [
                ...array_intersect(BattleBallot::SKILLS, $scoredSkills->all()),
                ...$scoredSkills->diff(BattleBallot::SKILLS)->values(),
            ];

            return view('battles.votes', [
                'battle' => $battle,
                'scorecards' => $scorecards,
                'names' => [
                    $battle->challenger_id => '@'.$battle->challenger->username,
                    $battle->challenged_id => '@'.$battle->challenged->username,
                ],
                'skills' => $skills,
            ]);
        }

        return response()->json(['data' => [
            'id' => $battle->id,
            'status' => $status,
            'scorecards' => $scorecards,
        ]]);
    }

    public function store(Request $request, Battle $battle): JsonResponse
    {
        $voterId = $request->user()->id;
        abort_if($battle->hasParticipant($voterId), 403);

        $ballot = DB::transaction(function () use ($request, $battle, $voterId) {
            $lockedBattle = Battle::lockForMutation($battle->id);
            abort_unless($lockedBattle->statusAt(now()) === Battle::VOTING, 409, 'Voting is closed.');
            abort_if($lockedBattle->ballots()->where('voter_id', $voterId)->exists(), 409, 'You have already voted.');

            $challenger = $lockedBattle->challenger_id;
            $challenged = $lockedBattle->challenged_id;
            $rules = ['skills' => ['required', 'array:'.implode(',', BattleBallot::SKILLS)]];

            foreach (BattleBallot::SKILLS as $skill) {
                $rules["skills.{$skill}"] = ['required', "array:{$challenger},{$challenged}"];
                $rules["skills.{$skill}.{$challenger}"] = ['required', 'integer:strict', 'between:1,5'];
                $rules["skills.{$skill}.{$challenged}"] = ['required', 'integer:strict', 'between:1,5'];
            }

            $scores = $request->validate($rules)['skills'];

            return $lockedBattle->ballots()->create([
                'voter_id' => $voterId,
                'skills' => $scores,
                'challenger_points' => array_sum(array_column($scores, $challenger)),
                'challenged_points' => array_sum(array_column($scores, $challenged)),
            ]);
        });

        PostHog::capture('battle_vote_cast', [
            'battle_id' => $battle->id,
            'challenger_points' => (int) $ballot->challenger_points,
            'challenged_points' => (int) $ballot->challenged_points,
        ]);

        return response()->json(['data' => ['skills' => $ballot->skills]], 201);
    }
}
