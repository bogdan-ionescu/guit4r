<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\PlayerActivity;
use App\Services\NotificationEmailDelivery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    public function store(Request $request, User $guitarist, NotificationEmailDelivery $emails): RedirectResponse
    {
        abort_unless($request->user()->isActiveGuitarist(), 403);
        abort_unless($request->user()->id !== $guitarist->id, 422, 'You cannot follow your own profile.');

        $changes = $request->user()->following()->syncWithoutDetaching([$guitarist->id]);
        if ($changes['attached'] !== []) {
            $follower = $request->user();
            $notification = new PlayerActivity(
                'New follower',
                "@{$follower->username} started following you.",
                route('guitarists.show', $follower->username, absolute: false),
                preferenceKey: 'new_followers',
            );
            $guitarist->notify($notification);
            $emails->send($guitarist, $notification);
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
