<?php

namespace App\Models;

use App\Models\Concerns\LocksForMutation;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'username', 'google_id'])]
#[Hidden(['password', 'remember_token', 'google_id', 'avatar_path', 'avatar_mime_type'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, LocksForMutation, Notifiable, SoftDeletes;

    public function recordings(): HasMany
    {
        return $this->hasMany(Recording::class);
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
            'password' => 'hashed',
        ];
    }
}
