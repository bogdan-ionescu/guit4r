<?php

namespace App\Models;

use App\Models\Concerns\LocksForMutation;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['email', 'token', 'token_hash', 'challenge', 'redeemed_at'])]
#[Hidden(['email', 'token', 'token_hash'])]
class Invitation extends Model
{
    use LocksForMutation;

    public static function unredeemed(mixed $token): ?self
    {
        if (! is_string($token) || strlen($token) !== 64) {
            return null;
        }

        return static::where('token_hash', hash('sha256', $token))->whereNull('redeemed_by_id')->first();
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id')->withTrashed();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'redeemed_by_id')->withTrashed();
    }

    public function signupUrl(): string
    {
        return rtrim(config('app.url'), '/').route('signup', ['invite' => $this->token], absolute: false);
    }

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'challenge' => 'boolean', 'redeemed_at' => 'immutable_datetime'];
    }
}
