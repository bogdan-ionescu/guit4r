<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['voter_id', 'skills', 'challenger_points', 'challenged_points'])]
class BattleBallot extends Model
{
    public const SKILLS = ['precision', 'rhythm', 'phrasing', 'originality', 'response'];

    protected function casts(): array
    {
        return ['skills' => 'array'];
    }
}
