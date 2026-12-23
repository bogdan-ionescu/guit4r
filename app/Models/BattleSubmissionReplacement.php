<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['battle_id', 'submission_id', 'requester_id', 'responder_id', 'audio_path', 'audio_type', 'status', 'responded_at'])]
class BattleSubmissionReplacement extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    public function battle(): BelongsTo
    {
        return $this->belongsTo(Battle::class);
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(BattleSubmission::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id')->withTrashed();
    }

    public function responder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responder_id')->withTrashed();
    }
}
