<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['guitarist_id', 'turn', 'audio_path', 'audio_type'])]
class BattleSubmission extends Model
{
    public function publicData(): array
    {
        return [
            'round' => intdiv($this->turn - 1, 2) + 1,
            'guitarist_id' => $this->guitarist_id,
            'audio_url' => route('battle-audio.show', $this, absolute: false),
        ];
    }
}
