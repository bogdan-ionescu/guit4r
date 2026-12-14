<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['guitarist_id', 'turn', 'audio_path', 'audio_type'])]
class BattleSubmission extends Model
{
    use HasPublicId;

    public function publicData(): array
    {
        return [
            'round' => intdiv($this->turn - 1, 2) + 1,
            'guitarist_id' => $this->guitarist_id,
            'play_count' => (int) $this->play_count,
            'audio_url' => route('battle-audio.show', $this, absolute: false),
        ];
    }
}
