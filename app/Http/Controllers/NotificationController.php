<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\BattleComment;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $notifications = $request->user()->notifications()->orderByDesc('id')->simplePaginate(20);
        $actorUsernames = $notifications->getCollection()->map(function ($notification) {
            preg_match('/@([A-Za-z0-9_-]+)/', $notification->data['message'] ?? '', $matches);

            return $matches[1] ?? null;
        })->filter()->unique()->values();
        $actors = User::withTrashed()->whereIn('username', $actorUsernames)->get()->keyBy('username');

        $notifications->getCollection()->each(function ($notification) use ($actors) {
            preg_match('/@([A-Za-z0-9_-]+)/', $notification->data['message'] ?? '', $matches);
            $username = $matches[1] ?? null;

            $notification->setAttribute('actor_username', $username);
            $notification->setRelation('actor', $actors->get($username));
        });

        return view('notifications.index', [
            'unreadNotificationsCount' => $request->user()->unreadNotifications()->count(),
            'notifications' => $notifications,
        ]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $item = $request->user()->notifications()->findOrFail($notification);
        $item->markAsRead();

        if (($item->data['title'] ?? null) === 'New battle comment') {
            $target = $item->data['target'];
            $battle = Battle::findOrFail($target['battle_id']);
            $comment = BattleComment::query()
                ->where('battle_id', $battle->id)
                ->findOrFail($target['comment_id']);

            return redirect(route('battles.show', $battle, absolute: false)."#comment-{$comment->id}");
        }

        return redirect($item->data['url']);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('notifications.index');
    }
}
