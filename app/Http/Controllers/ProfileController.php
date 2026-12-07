<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\User;
use App\Services\AudioStorage;
use App\Services\AvatarStorage;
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
            'avatar_url' => $guitarist->avatarUrl(),
            'recordings' => $guitarist->recordings()->latest('id')->get()->map->publicData(),
            'completed_battles' => $completed->map(fn (Battle $battle) => [
                'id' => $battle->id,
                'url' => route('battles.show', $battle, absolute: false),
                'result' => $battle->result(),
            ]),
        ];

        if ($request->prefers(['application/json', 'text/html']) === 'text/html') {
            return view('guitarists.show', ['profile' => $data, 'guitarist' => $guitarist]);
        }

        return response()->json(['data' => $data]);
    }

    public function destroy(Request $request, User $guitarist, AudioStorage $audio, AvatarStorage $avatars): Response
    {
        [$paths, $avatar] = DB::transaction(function () use ($guitarist) {
            $owner = User::lockForMutation($guitarist->id);
            $paths = $owner->recordings()->pluck('audio_path')->all();
            $avatar = $owner->avatar_path;
            $owner->recordings()->delete();
            $owner->avatar_path = null;
            $owner->avatar_mime_type = null;
            $owner->save();
            $owner->delete();

            return [$paths, $avatar];
        });

        $audio->delete($paths);
        $avatars->delete($avatar);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
