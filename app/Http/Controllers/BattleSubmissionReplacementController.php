<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\BattleSubmission;
use App\Models\BattleSubmissionReplacement;
use App\Services\AudioStorage;
use App\Services\BattleUploadNotifications;
use App\Services\CopyrightAudioRestrictions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BattleSubmissionReplacementController extends Controller
{
    public function store(
        Request $request,
        Battle $battle,
        BattleSubmission $submission,
        AudioStorage $audio,
        CopyrightAudioRestrictions $restrictions,
        BattleUploadNotifications $notifications,
    ): JsonResponse {
        $data = $request->validate([
            'audio' => AudioStorage::RULES,
        ]);
        $requester = $request->user();
        abort_unless($battle->hasParticipant($requester->id), 403);
        $path = null;

        try {
            $replacement = DB::transaction(function () use ($battle, $submission, $requester, $data, $audio, $restrictions, &$path) {
                $lockedBattle = Battle::lockForMutation($battle->id);
                abort_unless(in_array($lockedBattle->statusAt(now()), [Battle::IN_PROGRESS, Battle::VOTING], true), 409, 'Takes can only be replaced before voting closes.');
                abort_if($restrictions->battleHasBlockedBackingTracks($lockedBattle), 409, 'A backing track in this battle is under copyright restriction.');
                abort_if($lockedBattle->submissionReplacements()->where('status', BattleSubmissionReplacement::PENDING)->exists(), 409, 'A take replacement is already waiting for approval.');

                $lockedSubmission = $lockedBattle->submissions()->lockForUpdate()->findOrFail($submission->id);
                abort_unless((int) $lockedSubmission->guitarist_id === $requester->id, 403, 'You can only request a replacement for your own take.');
                abort_if($restrictions->isBlocked($lockedSubmission), 409, 'A restricted take cannot be replaced.');
                ['path' => $path, 'type' => $type] = $audio->store($data['audio'], 'battle-submission-replacements');

                return $lockedBattle->submissionReplacements()->create([
                    'submission_id' => $lockedSubmission->id,
                    'requester_id' => $requester->id,
                    'audio_path' => $path,
                    'audio_type' => $type,
                    'status' => BattleSubmissionReplacement::PENDING,
                ]);
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $audio->delete($path);
            }

            throw $exception;
        }

        $notifications->takeReplacementRequested($battle, $requester, $replacement->submission->turn);

        return response()->json(['data' => ['id' => $replacement->id, 'status' => $replacement->status]], 201);
    }

    public function approve(
        Request $request,
        Battle $battle,
        BattleSubmissionReplacement $replacement,
        AudioStorage $audio,
        CopyrightAudioRestrictions $restrictions,
        BattleUploadNotifications $notifications,
    ): JsonResponse {
        return $this->respond($request, $battle, $replacement, true, $audio, $restrictions, $notifications);
    }

    public function reject(
        Request $request,
        Battle $battle,
        BattleSubmissionReplacement $replacement,
        AudioStorage $audio,
        CopyrightAudioRestrictions $restrictions,
        BattleUploadNotifications $notifications,
    ): JsonResponse {
        return $this->respond($request, $battle, $replacement, false, $audio, $restrictions, $notifications);
    }

    public function cancel(Request $request, Battle $battle, BattleSubmissionReplacement $replacement, AudioStorage $audio): JsonResponse
    {
        $viewer = $request->user();
        abort_unless($battle->hasParticipant($viewer->id), 403);
        $path = DB::transaction(function () use ($battle, $replacement, $viewer) {
            $lockedBattle = Battle::lockForMutation($battle->id);
            abort_unless(in_array($lockedBattle->statusAt(now()), [Battle::IN_PROGRESS, Battle::VOTING], true), 409);
            $lockedReplacement = $lockedBattle->submissionReplacements()->whereKey($replacement->id)->lockForUpdate()->firstOrFail();
            abort_unless((int) $lockedReplacement->requester_id === $viewer->id, 403);
            abort_unless($lockedReplacement->status === BattleSubmissionReplacement::PENDING, 409);
            $path = $lockedReplacement->audio_path;
            $lockedReplacement->forceFill([
                'audio_path' => null,
                'audio_type' => null,
                'status' => BattleSubmissionReplacement::CANCELLED,
                'responded_at' => now(),
            ])->save();

            return $path;
        });

        if ($path !== null) {
            $audio->delete($path);
        }

        return response()->json(['data' => ['status' => BattleSubmissionReplacement::CANCELLED]]);
    }

    public function play(
        Request $request,
        Battle $battle,
        BattleSubmissionReplacement $replacement,
        AudioStorage $audio,
        CopyrightAudioRestrictions $restrictions,
    ): BinaryFileResponse|StreamedResponse {
        abort_unless($battle->hasParticipant((int) $request->user()?->id), 403);
        abort_unless(in_array($battle->statusAt(now()), [Battle::IN_PROGRESS, Battle::VOTING], true), 404);
        abort_if($restrictions->battleHasBlockedBackingTracks($battle), 404);
        $pending = $battle->submissionReplacements()->whereKey($replacement->id)
            ->where('status', BattleSubmissionReplacement::PENDING)->firstOrFail();
        abort_unless($pending->audio_path && $pending->audio_type, 404);

        return $audio->play($pending->audio_path, $pending->audio_type);
    }

    private function respond(
        Request $request,
        Battle $battle,
        BattleSubmissionReplacement $replacement,
        bool $approved,
        AudioStorage $audio,
        CopyrightAudioRestrictions $restrictions,
        BattleUploadNotifications $notifications,
    ): JsonResponse {
        $viewer = $request->user();
        abort_unless($battle->hasParticipant($viewer->id), 403);
        $pathToDelete = null;
        $oldPath = null;

        [$requester, $turn] = DB::transaction(function () use ($battle, $replacement, $viewer, $approved, $restrictions, &$pathToDelete, &$oldPath) {
            $lockedBattle = Battle::lockForMutation($battle->id);
            $status = $lockedBattle->statusAt(now());
            abort_unless(in_array($status, [Battle::IN_PROGRESS, Battle::VOTING], true)
                || (! $approved && $status === Battle::CONCLUDED), 409, 'This replacement can no longer be approved.');
            $lockedReplacement = $lockedBattle->submissionReplacements()->whereKey($replacement->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedReplacement->status === BattleSubmissionReplacement::PENDING, 409, 'This request has already been resolved.');
            abort_unless((int) $lockedReplacement->requester_id !== $viewer->id, 403, 'You cannot approve your own replacement request.');
            $submission = $lockedBattle->submissions()->lockForUpdate()->findOrFail($lockedReplacement->submission_id);

            if ($approved) {
                abort_unless(in_array($status, [Battle::IN_PROGRESS, Battle::VOTING], true), 409, 'Voting has closed.');
                abort_if($restrictions->battleHasBlockedBackingTracks($lockedBattle), 409, 'A backing track in this battle is under copyright restriction.');
                abort_if($restrictions->isBlocked($submission), 409, 'A restricted take cannot be replaced.');
                $oldPath = $submission->audio_path;
                $submission->forceFill([
                    'audio_path' => $lockedReplacement->audio_path,
                    'audio_type' => $lockedReplacement->audio_type,
                    'play_count' => 0,
                ])->save();
            } else {
                $pathToDelete = $lockedReplacement->audio_path;
            }

            $lockedReplacement->forceFill([
                'audio_path' => null,
                'audio_type' => null,
                'status' => $approved ? BattleSubmissionReplacement::APPROVED : BattleSubmissionReplacement::REJECTED,
                'responder_id' => $viewer->id,
                'responded_at' => now(),
            ])->save();

            return [$lockedReplacement->requester, $submission->turn];
        });

        if ($pathToDelete !== null) {
            $audio->delete($pathToDelete);
        }
        if ($oldPath !== null) {
            $audio->delete($oldPath);
        }

        $notifications->takeReplacementResolved($battle, $requester, $turn, $approved);

        return response()->json(['data' => ['status' => $approved ? BattleSubmissionReplacement::APPROVED : BattleSubmissionReplacement::REJECTED]]);
    }
}
