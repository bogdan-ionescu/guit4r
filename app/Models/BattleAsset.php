<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\HasCopyrightBlock;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['guitarist_id', 'title', 'audio_path', 'audio_type'])]
class BattleAsset extends Model
{
    use HasCopyrightBlock, HasPublicId;

    public function battle(): BelongsTo
    {
        return $this->belongsTo(Battle::class);
    }

    public function publicData(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'guitarist_id' => $this->guitarist_id,
            'audio_url' => route('battle-assets.play', $this, absolute: false),
            'download_url' => route('battle-assets.download', $this, absolute: false),
        ];
    }
}
