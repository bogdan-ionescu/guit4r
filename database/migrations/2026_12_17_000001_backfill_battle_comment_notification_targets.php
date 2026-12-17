<?php

use App\Models\BattleComment;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $lastCommentIds = [];

        DB::table('notifications')
            ->where('type', 'App\Notifications\PlayerActivity')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->each(function ($notification) use (&$lastCommentIds): void {
                    $data = json_decode($notification->data, true, flags: JSON_THROW_ON_ERROR);
                    if (($data['title'] ?? null) !== 'New battle comment') {
                        return;
                    }
                    if (isset($data['target']['type'], $data['target']['battle_id'], $data['target']['comment_id'])) {
                        return;
                    }

                    $urlPath = parse_url($data['url'] ?? '', PHP_URL_PATH) ?: '';
                    if (! preg_match('~(?:^|/)battles/([^/]+)$~', $urlPath, $pathMatch)) {
                        throw new RuntimeException("Cannot identify battle for notification {$notification->id}.");
                    }

                    $routeKey = $pathMatch[1];
                    $battleQuery = DB::table('battles');
                    if (ctype_digit($routeKey)) {
                        $battleQuery->where(function ($query) use ($routeKey): void {
                            $query->where('id', (int) $routeKey)->orWhere('public_id', $routeKey);
                        });
                    } else {
                        $battleQuery->where('public_id', $routeKey);
                    }
                    $battle = $battleQuery->first();
                    if (! $battle) {
                        throw new RuntimeException("Cannot identify battle for notification {$notification->id}.");
                    }

                    $commentId = null;
                    if (preg_match('/#comment-(\d+)$/', $data['url'] ?? '', $commentMatch)) {
                        $commentId = (int) $commentMatch[1];
                    }

                    if (! $commentId) {
                        preg_match('/@([A-Za-z0-9_-]+)/', $data['message'] ?? '', $actorMatch);
                        $author = isset($actorMatch[1])
                            ? User::withTrashed()->where('username', $actorMatch[1])->first()
                            : null;
                        if (! $author) {
                            throw new RuntimeException("Cannot identify comment author for notification {$notification->id}.");
                        }

                        $mappingKey = $notification->notifiable_id.':'.$battle->id.':'.$author->id;
                        $commentQuery = BattleComment::query()
                            ->where('battle_id', $battle->id)
                            ->where('author_id', $author->id)
                            ->where('created_at', '<=', $notification->created_at)
                            ->orderBy('created_at')
                            ->orderBy('id');
                        if (isset($lastCommentIds[$mappingKey])) {
                            $commentQuery->where('id', '>', $lastCommentIds[$mappingKey]);
                        }
                        $comment = $commentQuery->first();
                        $commentId = $comment?->id;
                        if ($comment) {
                            $lastCommentIds[$mappingKey] = (int) $comment->id;
                        }
                    }

                    $commentExists = DB::table('battle_comments')
                        ->where('id', $commentId)
                        ->where('battle_id', $battle->id)
                        ->exists();
                    if (! $commentExists) {
                        throw new RuntimeException("Cannot identify comment for notification {$notification->id}.");
                    }

                    $data['target'] = [
                        'type' => 'battle_comment',
                        'battle_id' => (int) $battle->id,
                        'comment_id' => (int) $commentId,
                    ];
                    DB::table('notifications')->where('id', $notification->id)->update([
                        'data' => json_encode($data, JSON_THROW_ON_ERROR),
                    ]);
            });
    }

    public function down(): void
    {
        // Keep this backfill when rolling back the migration record. The target is
        // additive JSON metadata, and the current application requires it to open
        // comment notifications. Older application versions safely ignore it.
    }
};
