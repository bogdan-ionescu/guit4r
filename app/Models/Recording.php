<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'audio_path', 'audio_type'])]
class Recording extends Model
{
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function publicData(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'audio_url' => route('recording-audio.show', $this, absolute: false),
        ];
    }
}
