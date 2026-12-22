<?php

namespace App\Http\Controllers;

use App\Models\BattleComment;
use App\Models\Recording;
use App\Models\User;
use App\Notifications\PlayerActivity;
use App\Services\NotificationEmailDelivery;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    public function storeComment(Request $request, BattleComment $comment, NotificationEmailDelivery $emails): JsonResponse|RedirectResponse
    {
        $owner = $comment->author;
        abort_unless($owner, 404);
        abort_if($request->user()->is($owner), 403, 'You cannot like your own comment.');

        return $this->store($request, $comment, $owner, new PlayerActivity(
            'Comment liked',
            "@{$request->user()->username} liked your comment.",
            route('battles.show', $comment->battle_id, absolute: false)."#comment-{$comment->id}",
            preferenceKey: 'comment_likes',
        ), $emails);
    }

    public function destroyComment(Request $request, BattleComment $comment): JsonResponse|RedirectResponse
    {
        return $this->destroy($request, $comment);
    }

    public function storeRecording(Request $request, Recording $recording, NotificationEmailDelivery $emails): JsonResponse|RedirectResponse
    {
        $owner = $recording->owner;
        abort_unless($owner && filled($owner->username), 404);
        abort_if($request->user()->is($owner), 403, 'You cannot like your own recording.');

        return $this->store($request, $recording, $owner, new PlayerActivity(
            'Recording liked',
            "@{$request->user()->username} liked your recording “{$recording->title}”.",
            route('guitarists.show', $owner->username, absolute: false)."#recording-{$recording->id}",
            preferenceKey: 'recording_likes',
        ), $emails);
    }

    public function destroyRecording(Request $request, Recording $recording): JsonResponse|RedirectResponse
    {
        return $this->destroy($request, $recording);
    }

    private function store(Request $request, Model $likeable, User $owner, PlayerActivity $notification, NotificationEmailDelivery $emails): JsonResponse|RedirectResponse
    {
        $like = $likeable->likes()->firstOrCreate(['user_id' => $request->user()->id]);
        if ($like->wasRecentlyCreated && ! $owner->trashed()) {
            $owner->notify($notification);
            $emails->send($owner, $notification);
        }

        return $this->response($request, $likeable, true);
    }

    private function destroy(Request $request, Model $likeable): JsonResponse|RedirectResponse
    {
        $likeable->likes()->where('user_id', $request->user()->id)->delete();

        return $this->response($request, $likeable, false);
    }

    private function response(Request $request, Model $likeable, bool $liked): JsonResponse|RedirectResponse
    {
        $data = [
            'like_count' => $likeable->likes()->count(),
            'liked_by_viewer' => $liked,
        ];

        return $request->expectsJson()
            ? response()->json(['data' => $data])
            : back();
    }
}
