<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['author_id', 'body'])]
class BattleComment extends Model
{
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id')->withTrashed();
    }

    public function publicData(): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => ['username' => $this->author->username],
        ];
    }
}
