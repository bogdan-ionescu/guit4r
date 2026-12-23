<?php

namespace App\Models;

use App\Models\Concerns\LocksForMutation;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'username', 'google_id', 'bio', 'location', 'external_url', 'accepts_challenges', 'notification_preferences'])]
#[Hidden(['password', 'remember_token', 'google_id', 'avatar_path', 'avatar_mime_type'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, LocksForMutation, Notifiable, SoftDeletes;

    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'guitarist_follows', 'followed_id', 'follower_id')->withTimestamps();
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'guitarist_follows', 'follower_id', 'followed_id')->withTimestamps();
    }

    public function sentInvitations(): HasMany
    {
        return $this->hasMany(Invitation::class, 'sender_id');
    }

    public function receivedInvitation(): HasOne
    {
        return $this->hasOne(Invitation::class, 'redeemed_by_id');
    }

    #[Scope]
    protected function withEmail(Builder $query, string $email): void
    {
        $query->whereRaw('LOWER(email) = ?', [Str::lower($email)]);
    }

    public function isActiveGuitarist(): bool
    {
        return filled($this->username) && ! $this->membership_pending;
    }

    /**
     * Stable PostHog distinct ID: the primary key, never the email or username, which can change.
     */
    public function getPostHogDistinctId(): string
    {
        return (string) $this->getAuthIdentifier();
    }

    /**
     * PostHog person properties. PII belongs on the person, not on event properties.
     *
     * @return array<string, mixed>
     */
    public function getPostHogProperties(): array
    {
        return array_filter([
            'email' => $this->email,
            'name' => $this->name,
            'username' => $this->username,
            'created_at' => $this->created_at?->toISOString(),
        ], fn ($value) => $value !== null);
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? route('avatars.show', [
            'guitarist' => $this->username,
            'image' => basename($this->avatar_path),
        ], absolute: false) : null;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'password' => 'hashed',
            'accepts_challenges' => 'boolean',
            'membership_pending' => 'boolean',
            'notification_preferences' => 'array',
        ];
    }
}
