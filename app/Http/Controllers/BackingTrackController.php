<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\Recording;
use Illuminate\View\View;

class BackingTrackController extends Controller
{
    public function index(): View
    {
        $sections = collect(config('backing_tracks.sections', []))
            ->map(function (array $section): array {
                $section['tracks'] = collect($section['tracks'] ?? [])
                    ->map(fn (array $track): array => $track + [
                        'src' => asset('audio/backing-tracks/'.$section['slug'].'/'.rawurlencode($track['file'])),
                    ])
                    ->all();

                return $section;
            })
            ->all();

        $memberRecordings = Recording::availableForBattles()
            ->with(['owner', 'battles.challenger', 'battles.challenged'])
            ->latest('id')->get();

        return view('backing-tracks.index', compact('sections', 'memberRecordings'));
    }
}
