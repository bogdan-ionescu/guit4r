<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\User;
use App\Services\AudioStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function show(Request $request, User $guitarist): JsonResponse|View
    {
        $completed = Battle::query()
            ->where(fn (Builder $query) => $query
                ->where('challenger_id', $guitarist->id)
                ->orWhere('challenged_id', $guitarist->id))
            ->withStatus(Battle::CONCLUDED, now())
            ->withResultTotals()
            ->latest('id')
            ->get();

        $data = [
            'username' => $guitarist->username,
            'recordings' => $guitarist->recordings()->latest('id')->get()->map->publicData(),
            'completed_battles' => $completed->map(fn (Battle $battle) => [
                'id' => $battle->id,
                'url' => route('battles.show', $battle, absolute: false),
                'result' => $battle->result(),
            ]),
        ];

        if ($request->prefers(['application/json', 'text/html']) === 'text/html') {
            return view('guitarists.show', ['profile' => $data]);
        }

        return response()->json(['data' => $data]);
    }

    public function destroy(Request $request, User $guitarist, AudioStorage $audio): Response
    {
        $paths = DB::transaction(function () use ($guitarist) {
            $owner = User::lockForMutation($guitarist->id);
            $paths = $owner->recordings()->pluck('audio_path')->all();
            $owner->recordings()->delete();
            $owner->delete();

            return $paths;
        });

        $audio->delete($paths);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
