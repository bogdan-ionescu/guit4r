<?php

namespace App\Http\Controllers;

use App\Mail\BattleCommentMail;
use App\Models\Battle;
use App\Notifications\PlayerActivity;
use App\Services\NotificationEmailDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PostHog\Laravel\Facades\PostHog;

class BattleCommentController extends Controller
{
    public function index(Request $request, Battle $battle): JsonResponse
    {
        $comments = $battle->comments()->with('author')->withCount('likes')->orderBy('id');
        if ($viewerId = $request->user()?->id) {
            $comments->withExists(['likes as liked_by_viewer' => fn ($query) => $query->where('user_id', $viewerId)]);
        }

        return response()->json(['data' => $comments->get()->map->publicData()]);
    }

    public function store(Request $request, Battle $battle, NotificationEmailDelivery $emails): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        $author = $request->user();
        $comment = $battle->comments()->create($data + ['author_id' => $author->id]);

        foreach ([$battle->challenger, $battle->challenged] as $player) {
            if (! $player->trashed() && ! $player->is($author)) {
                $notification = new PlayerActivity(
                    'New battle comment',
                    "@{$author->username} commented on your battle.",
                    route('battles.show', $battle, absolute: false)."#comment-{$comment->id}",
                    ['type' => 'battle_comment', 'battle_id' => $battle->id, 'comment_id' => $comment->id],
                    'battle_comments',
                );
                $player->notify($notification);
                $emails->send($player, $notification, new BattleCommentMail($author->username, $battle->shareUrl()."#comment-{$comment->id}"));
            }
        }

        PostHog::capture('battle_comment_posted', [
            'battle_id' => $battle->id,
            'comment_length' => mb_strlen($data['body']),
        ]);

        return response()->json(['data' => $comment->publicData()], 201);
    }
}
