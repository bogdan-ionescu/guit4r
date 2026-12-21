<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['recording_id', 'user_id', 'event', 'license_version'])]
class RecordingBackingTrackLicenseHistory extends Model
{
    protected $table = 'recording_backing_track_license_history';

    public function recording(): BelongsTo
    {
        return $this->belongsTo(Recording::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
