<?php

namespace App\Services;

use App\Models\Battle;
use App\Models\BattleAsset;
use App\Models\BattleSubmission;
use App\Models\Recording;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CopyrightAudioRestrictions
{
    public function setBlocked(string $type, int $id, bool $blocked, string $reason): Model
    {
        $model = DB::transaction(function () use ($type, $id, $blocked, $reason) {
            $candidate = $this->find($type, $id);
            $query = $candidate->newQuery();
            if ($candidate instanceof Recording) {
                $query->withTrashed();
            }
            $model = $query->lockForUpdate()->findOrFail($id);
            $model->forceFill([
                'copyright_blocked_at' => $blocked ? now() : null,
                'copyright_block_reason' => $blocked ? $reason : null,
            ])->save();

            DB::table('copyright_audio_events')->insert([
                'audio_type' => $model::class,
                'audio_id' => $model->getKey(),
                'action' => $blocked ? 'blocked' : 'restored',
                'reason' => $reason,
                'created_at' => now(),
            ]);

            return $model;
        });

        return $model->refresh();
    }

    public function find(string $type, int $id): Model
    {
        return match ($type) {
            'recording' => Recording::withTrashed()->findOrFail($id),
            'submission' => BattleSubmission::findOrFail($id),
            'asset' => BattleAsset::findOrFail($id),
            default => throw ValidationException::withMessages(['type' => 'Choose recording, submission, or asset.']),
        };
    }

    public function isBlocked(Recording|BattleSubmission|BattleAsset $audio): bool
    {
        if ($audio->isCopyrightBlocked()) {
            return true;
        }

        return ! $audio instanceof Recording && $this->battleHasBlockedBackingTracks($audio->battle);
    }

    public function canAccessRecording(Recording $recording): bool
    {
        if ($this->isBlocked($recording)) {
            return false;
        }

        return ! $recording->trashed() || $recording->battles()->exists();
    }

    public function battleHasBlockedBackingTracks(Battle $battle): bool
    {
        return DB::table('battle_recording')
            ->join('recordings', 'recordings.id', '=', 'battle_recording.recording_id')
            ->where('battle_recording.battle_id', $battle->id)
            ->whereNotNull('recordings.copyright_blocked_at')
            ->exists();
    }
}
