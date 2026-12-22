<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['title', 'description', 'track_type', 'genre', 'tuning', 'musical_key', 'bpm', 'gear', 'audio_path', 'audio_type', 'backing_track_available', 'backing_track_license_version', 'backing_track_license_accepted_at'])]
class Recording extends Model
{
    use HasPublicId, SoftDeletes;

    public const BACKING_TRACK_LICENSE_VERSION = 'backing-track-v1';

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function battles(): BelongsToMany
    {
        return $this->belongsToMany(Battle::class, 'battle_recording')
            ->withPivot('added_by_id')->withTimestamps();
    }

    public function backingTrackLicenseHistory(): HasMany
    {
        return $this->hasMany(RecordingBackingTrackLicenseHistory::class);
    }

    #[Scope]
    protected function availableForBattles(Builder $query): void
    {
        $query->where('backing_track_available', true)
            ->whereNull('copyright_blocked_at')
            ->whereHas('owner', fn (Builder $owner) => $owner->whereNull('users.deleted_at'));
    }

    public function isCopyrightBlocked(): bool
    {
        return $this->copyright_blocked_at !== null;
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function publicData(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'track_type' => $this->track_type,
            'genre' => $this->genre,
            'tuning' => $this->tuning,
            'musical_key' => $this->musical_key,
            'bpm' => $this->bpm === null ? null : (int) $this->bpm,
            'gear' => $this->gear,
            'play_count' => (int) $this->play_count,
            'like_count' => (int) ($this->likes_count ?? 0),
            'liked_by_viewer' => (bool) ($this->liked_by_viewer ?? false),
            'audio_url' => route('recording-audio.show', $this, absolute: false),
            'backing_track_available' => (bool) $this->backing_track_available,
            'backing_track_license_version' => $this->backing_track_license_version,
        ];
    }
}
