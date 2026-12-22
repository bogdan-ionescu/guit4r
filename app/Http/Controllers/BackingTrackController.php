<?php

namespace App\Http\Controllers;

use App\Models\Recording;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BackingTrackController extends Controller
{
    public function index(Request $request): View
    {
        $type = $request->query('type', 'all');
        if (! is_string($type) || ! in_array($type, ['all', 'song', 'drum_loop', 'full_backing_track', 'other'], true)) {
            $type = 'all';
        }

        $memberRecordings = Recording::availableForBattles()
            ->with(['owner', 'battles.challenger', 'battles.challenged'])
            ->latest('id')->get();
        if ($type !== 'all') {
            $memberRecordings = $memberRecordings->filter(fn (Recording $recording): bool => ($recording->track_type ?: 'other') === $type)->values();
        }

        return view('backing-tracks.index', compact('memberRecordings', 'type'));
    }
}
