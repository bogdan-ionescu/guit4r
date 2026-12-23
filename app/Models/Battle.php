<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\LocksForMutation;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['challenger_id', 'challenged_id', 'status', 'voting_ends_at'])]
class Battle extends Model
{
    use HasPublicId, LocksForMutation;

    public const PENDING = 'pending';

    public const DECLINED = 'declined';

    public const IN_PROGRESS = 'in_progress';

    public const VOTING = 'voting';

    public const CONCLUDED = 'concluded';

    public const STATUS_LABELS = [
        self::PENDING => 'Pending',
        self::DECLINED => 'Declined',
        self::IN_PROGRESS => 'In progress',
        self::VOTING => 'Voting open',
        self::CONCLUDED => 'Voting closed',
    ];

    public static function issue(int $challengerId, int $opponentId): self
    {
        return self::create([
            'challenger_id' => $challengerId,
            'challenged_id' => $opponentId,
            'status' => self::PENDING,
        ]);
    }

    public function shareUrl(): string
    {
        return rtrim(config('app.url'), '/').route('battles.show', $this, absolute: false);
    }

    public function challenger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'challenger_id')->withTrashed();
    }

    public function challenged(): BelongsTo
    {
        return $this->belongsTo(User::class, 'challenged_id')->withTrashed();
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(BattleSubmission::class);
    }

    public function submissionReplacements(): HasMany
    {
        return $this->hasMany(BattleSubmissionReplacement::class);
    }

    public function assets(): HasMany
    {
        return $this->hasMany(BattleAsset::class);
    }

    public function backingTracks(): BelongsToMany
    {
        return $this->belongsToMany(Recording::class, 'battle_recording')
            ->withTrashed()->with('owner')->withPivot('added_by_id')->withTimestamps();
    }

    public function allowsAssetUploads(): bool
    {
        return in_array($this->status, [self::PENDING, self::IN_PROGRESS], true);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(BattleComment::class);
    }

    public function hasParticipant(int $guitaristId): bool
    {
        return in_array($guitaristId, [$this->challenger_id, $this->challenged_id], true);
    }

    public function turnDetails(int $turn): array
    {
        return [
            'guitarist_id' => $turn % 2 === 1 ? $this->challenger_id : $this->challenged_id,
            'round' => intdiv($turn - 1, 2) + 1,
        ];
    }

    public function statusAt(CarbonInterface $time): string
    {
        if ($this->status === self::VOTING && $this->voting_ends_at->lte($time)) {
            return self::CONCLUDED;
        }

        return $this->status;
    }

    public function ballots(): HasMany
    {
        return $this->hasMany(BattleBallot::class);
    }

    #[Scope]
    protected function withStatus(Builder $query, string $status, CarbonInterface $time): void
    {
        match ($status) {
            self::VOTING => $query->where('status', self::VOTING)->where('voting_ends_at', '>', $time),
            self::CONCLUDED => $query->where('status', self::VOTING)->where('voting_ends_at', '<=', $time),
            default => $query->where('status', $status),
        };
    }

    #[Scope]
    protected function withResultTotals(Builder $query): void
    {
        $query->withCount('ballots')
            ->withSum('ballots', 'challenger_points')
            ->withSum('ballots', 'challenged_points');
    }

    public function result(): array
    {
        $challengerPoints = (int) $this->ballots_sum_challenger_points;
        $challengedPoints = (int) $this->ballots_sum_challenged_points;
        $outcome = match (true) {
            (int) $this->ballots_count === 0 => 'no_votes',
            $challengerPoints === $challengedPoints => 'draw',
            default => 'winner',
        };

        $winner = match ($challengerPoints <=> $challengedPoints) {
            1 => $this->challenger_id,
            -1 => $this->challenged_id,
            0 => null,
        };

        return [
            'outcome' => $outcome,
            'winner_id' => $winner,
            'totals' => [
                $this->challenger_id => $challengerPoints,
                $this->challenged_id => $challengedPoints,
            ],
        ];
    }

    protected function casts(): array
    {
        return ['voting_ends_at' => 'immutable_datetime'];
    }
}
