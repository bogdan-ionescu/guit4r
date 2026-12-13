<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['voter_id', 'skills', 'challenger_points', 'challenged_points'])]
class BattleBallot extends Model
{
    public const SKILLS = ['precision', 'rhythm', 'feel', 'phrasing', 'creativity'];

    public const SKILL_DESCRIPTIONS = [
        'precision' => 'Clean execution, accuracy, articulation',
        'rhythm' => 'Timing, groove, rhythmic control',
        'feel' => 'Emotion, expression, dynamics',
        'phrasing' => 'Structure, pauses, tension and resolution',
        'creativity' => 'Inventiveness, originality, unexpected choices',
    ];

    public function voter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voter_id')->withTrashed();
    }

    protected function casts(): array
    {
        return ['skills' => 'array'];
    }
}
