<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PlayerActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function store(Request $request, User $guitarist): RedirectResponse
    {
        abort_unless($request->user()->isActiveGuitarist(), 403);
        abort_unless($request->user()->id !== $guitarist->id, 422, 'You cannot follow your own profile.');

        $changes = $request->user()->following()->syncWithoutDetaching([$guitarist->id]);
        if ($changes['attached'] !== []) {
            $follower = $request->user();
            $guitarist->notify(new PlayerActivity(
                'New follower',
                "@{$follower->username} started following you.",
                route('guitarists.show', $follower->username, absolute: false),
            ));
        }

        return back();
    }

    public function destroy(Request $request, User $guitarist): RedirectResponse
    {
        abort_unless($request->user()->isActiveGuitarist(), 403);
        $request->user()->following()->detach($guitarist->id);

        return back();
    }
}
