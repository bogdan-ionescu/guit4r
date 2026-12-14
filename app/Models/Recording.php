<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['title', 'description', 'tuning', 'gear', 'audio_path', 'audio_type'])]
class Recording extends Model
{
    use HasPublicId;

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function publicData(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'tuning' => $this->tuning,
            'gear' => $this->gear,
            'play_count' => (int) $this->play_count,
            'audio_url' => route('recording-audio.show', $this, absolute: false),
        ];
    }
}
