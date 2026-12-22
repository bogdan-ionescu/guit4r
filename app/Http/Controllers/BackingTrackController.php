<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\Recording;
use Illuminate\View\View;

class BackingTrackController extends Controller
{
    public function index(): View
    {
        $memberRecordings = Recording::availableForBattles()
            ->with(['owner', 'battles.challenger', 'battles.challenged'])
            ->latest('id')->get();

        return view('backing-tracks.index', compact('memberRecordings'));
    }
}
