<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\BattleSubmission;
use App\Models\BattleSubmissionReplacement;
use App\Services\AudioStorage;
use App\Services\BattleUploadNotifications;
use App\Services\CopyrightAudioRestrictions;
use App\Services\ProfileActivityNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use PostHog\Laravel\Facades\PostHog;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BattleSubmissionController extends Controller
{
    public function store(
        Request $request,
        Battle $battle,
        AudioStorage $audio,
        BattleUploadNotifications $notifications,
        ProfileActivityNotifications $activity,
        CopyrightAudioRestrictions $restrictions,
    ): JsonResponse {
        $guitaristId = $request->user()->id;
        abort_unless($battle->hasParticipant($guitaristId), 403);

        $path = null;

        try {
            $submission = DB::transaction(function () use ($request, $battle, $guitaristId, $audio, $restrictions, &$path) {
                $lockedBattle = Battle::lockForMutation($battle->id);
                abort_unless($lockedBattle->status === Battle::IN_PROGRESS, 409);
                abort_if($restrictions->battleHasBlockedBackingTracks($lockedBattle), 409, 'A backing track in this battle is under copyright restriction.');
                abort_if($lockedBattle->submissionReplacements()->where('status', BattleSubmissionReplacement::PENDING)->exists(), 409, 'A take replacement request is waiting for approval.');

                $turn = $lockedBattle->submissions()->count() + 1;
                $next = $lockedBattle->turnDetails($turn);
                abort_unless($next['guitarist_id'] === $guitaristId, 409, 'Wait for your turn.');

                $data = $request->validate([
                    'round' => ['required', 'integer', 'between:1,2'],
                    'audio' => AudioStorage::RULES,
                ]);
                abort_unless($next['round'] === (int) $data['round'], 409, 'This round is not open.');

                ['path' => $path, 'type' => $type] = $audio->store($data['audio'], 'battle-submissions');
                $submission = $lockedBattle->submissions()->create([
                    'guitarist_id' => $guitaristId,
                    'turn' => $turn,
                    'audio_path' => $path,
                    'audio_type' => $type,
                ]);

                if ($turn === 4) {
                    $lockedBattle->update([
                        'status' => Battle::VOTING,
                        'voting_ends_at' => $submission->created_at->copy()->addMinutes(config('battles.voting_minutes')),
                    ]);
                }

                return $submission;
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $audio->delete($path);
            }

            throw $exception;
        }

        $notifications->takePublished($battle, $request->user(), $submission->turn);
        $activity->publishedBattleTake($request->user(), $battle, $submission->turn);
        if ($submission->turn === 4) {
            $activity->battleVotingStarted($battle);
        }

        PostHog::capture('battle_take_submitted', [
            'battle_id' => $battle->id,
            'turn' => $submission->turn,
            'round' => (int) $request->input('round'),
            'opened_voting' => $submission->turn === 4,
        ]);

        return response()->json(['data' => $submission->publicData()], 201);
    }

    public function recordPlay(BattleSubmission $submission, CopyrightAudioRestrictions $restrictions): Response
    {
        abort_if($restrictions->isBlocked($submission), 404);
        BattleSubmission::whereKey($submission->id)->toBase()->increment('play_count');

        return response()->noContent();
    }

    public function show(BattleSubmission $submission, AudioStorage $audio, CopyrightAudioRestrictions $restrictions): BinaryFileResponse|StreamedResponse
    {
        abort_if($restrictions->isBlocked($submission), 404);

        return $audio->play($submission->audio_path, $submission->audio_type);
    }

    public function downloadOriginal(BattleSubmission $submission, AudioStorage $audio, CopyrightAudioRestrictions $restrictions): StreamedResponse
    {
        abort_if($restrictions->isBlocked($submission), 404);

        return $audio->downloadWav($submission->audio_path, $submission->audio_type, "take-{$submission->turn}.wav");
    }
}
