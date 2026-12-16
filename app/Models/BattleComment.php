<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['author_id', 'body'])]
class BattleComment extends Model
{
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function publicData(): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => ['username' => $this->author->username],
            'like_count' => (int) ($this->likes_count ?? 0),
            'liked_by_viewer' => (bool) ($this->liked_by_viewer ?? false),
        ];
    }
}
