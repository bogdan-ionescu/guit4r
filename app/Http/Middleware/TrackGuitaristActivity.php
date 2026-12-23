<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TrackGuitaristActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->isActiveGuitarist() && $request->hasSession()) {
            $now = now();
            $lastRecorded = $request->session()->get('guitarist_last_seen_recorded_at', 0);
            $interval = (int) config('activity.last_seen_interval_seconds', 1);
            if ($lastRecorded <= $now->timestamp - max(1, $interval)) {
                DB::table('users')->where('id', $user->id)->update(['last_seen_at' => $now]);
                $request->session()->put('guitarist_last_seen_recorded_at', $now->timestamp);
            }
        }

        return $next($request);
    }
}
