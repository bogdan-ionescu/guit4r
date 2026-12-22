<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\Recording;
use App\Services\BattleUploadNotifications;
use App\Services\CopyrightAudioRestrictions;
use App\Services\ProfileActivityNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class BattleBackingTrackController extends Controller
{
    public function store(Request $request, Battle $battle, CopyrightAudioRestrictions $restrictions, BattleUploadNotifications $notifications, ProfileActivityNotifications $profileNotifications): JsonResponse
    {
        $data = $request->validate(['recording_id' => ['required', 'integer']]);
        $guitaristId = $request->user()->id;
        abort_unless($battle->hasParticipant($guitaristId), 403);

        $recordingTitle = DB::transaction(function () use ($battle, $guitaristId, $data, $restrictions) {
            $lockedBattle = Battle::lockForMutation($battle->id);
            abort_unless($lockedBattle->allowsAssetUploads(), 409, 'This battle is not accepting backing tracks.');
            abort_if($restrictions->battleHasBlockedBackingTracks($lockedBattle), 409, 'A backing track in this battle is under copyright restriction.');

            $recording = Recording::availableForBattles()->whereKey($data['recording_id'])->lockForUpdate()->first();
            abort_unless($recording, 422, 'Choose an available backing track.');
            abort_if($lockedBattle->backingTracks()->whereKey($recording->id)->exists(), 409, 'This backing track is already attached.');

            $lockedBattle->backingTracks()->attach($recording->id, ['added_by_id' => $guitaristId]);

            return $recording->title;
        });
        $notifications->backingTrackAttached($battle, $request->user(), $recordingTitle);
        $otherPlayerId = $battle->challenger_id === $guitaristId ? $battle->challenged_id : $battle->challenger_id;
        $profileNotifications->attachedBackingTrack($request->user(), $battle, $recordingTitle, $otherPlayerId);

        return response()->json(['data' => ['recording_id' => (int) $data['recording_id']]], 201);
    }

    public function destroy(Request $request, Battle $battle, Recording $recording): Response
    {
        abort_unless($battle->hasParticipant($request->user()->id), 403);

        return DB::transaction(function () use ($battle, $recording) {
            $lockedBattle = Battle::lockForMutation($battle->id);
            abort_if($lockedBattle->submissions()->exists(), 409, 'Backing tracks cannot be removed after battle takes have been submitted.');
            abort_unless($lockedBattle->backingTracks()->whereKey($recording->id)->exists(), 404);
            $lockedBattle->backingTracks()->detach($recording->id);

            return response()->noContent();
        });
    }
}
