<?php

namespace App\Services;

use App\Models\Battle;
use App\Models\User;

class MyBattleTaskCounter
{
    public function count(User $viewer): int
    {
        $pendingChallenges = Battle::query()
            ->where('status', Battle::PENDING)
            ->where('challenged_id', $viewer->id)
            ->count();

        $roundsToUpload = Battle::query()
            ->where('status', Battle::IN_PROGRESS)
            ->where(fn ($query) => $query
                ->where('challenger_id', $viewer->id)
                ->orWhere('challenged_id', $viewer->id))
            ->withCount('submissions')
            ->get(['id', 'challenger_id', 'challenged_id'])
            ->filter(fn (Battle $battle) => $battle->turnDetails($battle->submissions_count + 1)['guitarist_id'] === $viewer->id)
            ->count();

        return $pendingChallenges + $roundsToUpload;
    }
}
