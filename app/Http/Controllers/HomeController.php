<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;

class HomeController extends Controller
{
    public function show(): View
    {
        $time = now();
        $featuredQuery = Battle::query()
            ->with(['challenger', 'challenged'])
            ->withCount(['submissions', 'comments', 'ballots'])
            ->latest('id');

        $featured = null;
        foreach ([Battle::VOTING, Battle::IN_PROGRESS, Battle::CONCLUDED, Battle::PENDING] as $status) {
            $featured = (clone $featuredQuery)->withStatus($status, $time)->first();
            if ($featured) {
                break;
            }
        }

        $recentBattlesQuery = $this->recentBattleQuery()
            ->with(['challenger', 'challenged'])
            ->withCount(['submissions', 'comments', 'ballots'])
            ->where(function (Builder $battles): void {
                $battles->whereIn('battles.status', [Battle::PENDING, Battle::IN_PROGRESS])
                    ->orWhere('battles.status', Battle::VOTING);
            });
        $recentBattles = $recentBattlesQuery->limit(5)->get();

        return view('home', [
            'featured' => $featured,
            'recentBattles' => $recentBattles,
            'statuses' => Battle::STATUS_LABELS,
            'time' => $time,
        ]);
    }

    private function recentBattleQuery(): Builder
    {
        $activityEvents = DB::table('battles')->selectRaw('id as battle_id, updated_at as activity_at');
        foreach (['battle_comments', 'battle_submissions', 'battle_assets', 'battle_ballots'] as $table) {
            $activityEvents->unionAll(DB::table($table)->selectRaw('battle_id, created_at as activity_at'));
        }

        $latestActivity = DB::query()
            ->fromSub($activityEvents, 'battle_activity_events')
            ->select('battle_id')
            ->selectRaw('MAX(activity_at) as latest_activity_at')
            ->groupBy('battle_id');

        return Battle::query()
            ->leftJoinSub($latestActivity, 'battle_activity', fn ($join) => $join->on('battles.id', '=', 'battle_activity.battle_id'))
            ->select('battles.*')
            ->orderByDesc('battle_activity.latest_activity_at')
            ->orderByDesc('battles.id');
    }
}
