<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\BattleBallot;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BattleBallotController extends Controller
{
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

        return response()->json(['data' => ['skills' => $ballot->skills]], 201);
    }
}
