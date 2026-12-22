<?php

namespace App\Http\Controllers;

use App\Models\Recording;
use App\Models\User;
use App\Services\AudioStorage;
use App\Services\CopyrightAudioRestrictions;
use App\Services\ProfileActivityNotifications;
use App\Support\PostHogLogs;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PostHog\Laravel\Facades\PostHog;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class RecordingController extends Controller
{
    private const METADATA_RULES = [
        'description' => ['nullable', 'string', 'max:2000'],
        'track_type' => ['nullable', 'string', 'in:song,drum_loop,full_backing_track'],
        'genre' => ['nullable', 'string', 'max:100'],
        'tuning' => ['nullable', 'string', 'max:100'],
        'musical_key' => ['nullable', 'string', 'max:100'],
        'bpm' => ['nullable', 'integer', 'min:20', 'max:300'],
        'gear' => ['nullable', 'string', 'max:200'],
    ];

    public function store(Request $request, User $guitarist, AudioStorage $audio, ProfileActivityNotifications $activity): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'audio' => AudioStorage::RULES,
            'backing_track_available' => ['sometimes', 'required', 'boolean'],
        ] + self::METADATA_RULES);
        $backingTrackAvailable = (bool) ($data['backing_track_available'] ?? false);
        $path = null;

        try {
            $recording = DB::transaction(function () use ($guitarist, $data, $audio, $backingTrackAvailable, &$path) {
                $owner = User::lockForMutation($guitarist->id);
                ['path' => $path, 'type' => $type] = $audio->store($data['audio'], 'recordings');
                $attributes = Arr::except($data, ['audio', 'backing_track_available']) + [
                    'audio_path' => $path,
                    'audio_type' => $type,
                    'backing_track_available' => $backingTrackAvailable,
                ];
                if ($backingTrackAvailable) {
                    $attributes += [
                        'backing_track_license_version' => Recording::BACKING_TRACK_LICENSE_VERSION,
                        'backing_track_license_accepted_at' => now(),
                    ];
                }
                $recording = $owner->recordings()->create($attributes);
                if ($backingTrackAvailable) {
                    $recording->backingTrackLicenseHistory()->create([
                        'user_id' => $owner->id,
                        'event' => 'accepted',
                        'license_version' => Recording::BACKING_TRACK_LICENSE_VERSION,
                    ]);
                }

                return $recording;
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $audio->delete($path);
            }

            PostHogLogs::error('Recording upload failed', ['exception_class' => $exception::class]);

            throw $exception;
        }

        PostHogLogs::info('Recording uploaded', ['recording_id' => $recording->id]);

        PostHog::capture('recording_uploaded', [
            'recording_id' => $recording->id,
            'has_description' => filled($data['description'] ?? null),
            'has_tuning' => filled($data['tuning'] ?? null),
            'has_gear' => filled($data['gear'] ?? null),
        ]);

        $activity->recordingPublished($guitarist, $recording);

        return response()->json(['data' => $recording->publicData()], 201);
    }

    public function update(Request $request, User $guitarist, Recording $recording): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'backing_track_available' => ['sometimes', 'required', 'boolean'],
        ] + self::METADATA_RULES);

        $updated = DB::transaction(function () use ($guitarist, $recording, $data) {
            $owner = User::lockForMutation($guitarist->id);
            $model = $owner->recordings()->findOrFail($recording->id);
            $available = array_key_exists('backing_track_available', $data)
                ? (bool) $data['backing_track_available']
                : (bool) $model->backing_track_available;
            unset($data['backing_track_available']);
            $model->fill($data);
            if ($available && ! $model->backing_track_available) {
                $model->backing_track_available = true;
                $model->backing_track_license_version = Recording::BACKING_TRACK_LICENSE_VERSION;
                $model->backing_track_license_accepted_at = now();
                $model->backingTrackLicenseHistory()->create([
                    'user_id' => $owner->id,
                    'event' => 'accepted',
                    'license_version' => Recording::BACKING_TRACK_LICENSE_VERSION,
                ]);
            } elseif (! $available && $model->backing_track_available) {
                $model->backing_track_available = false;
                $model->backingTrackLicenseHistory()->create([
                    'user_id' => $owner->id,
                    'event' => 'withdrawn',
                    'license_version' => $model->backing_track_license_version,
                ]);
            }
            $model->save();

            return $model;
        });

        return response()->json(['data' => $updated->publicData()]);
    }

    public function destroy(User $guitarist, Recording $recording, AudioStorage $audio): Response
    {
        $recordingToDelete = DB::transaction(function () use ($guitarist, $recording) {
            $owner = User::lockForMutation($guitarist->id);
            $model = $owner->recordings()->findOrFail($recording->id);
            $hasBattles = $model->battles()->exists();
            $model->delete();

            return $hasBattles ? null : $model->audio_path;
        });

        if ($recordingToDelete !== null) {
            $audio->delete($recordingToDelete);
        }

        return response()->noContent();
    }

    public function recordPlay(Recording $recording, CopyrightAudioRestrictions $restrictions): Response
    {
        abort_unless($restrictions->canAccessRecording($recording), 404);

        Recording::whereKey($recording->id)->toBase()->increment('play_count');

        return response()->noContent();
    }

    public function show(Recording $recording, AudioStorage $audio, CopyrightAudioRestrictions $restrictions): BinaryFileResponse|StreamedResponse
    {
        abort_unless($restrictions->canAccessRecording($recording), 404);

        return $audio->play($recording->audio_path, $recording->audio_type);
    }

    public function downloadOriginal(Recording $recording, AudioStorage $audio, CopyrightAudioRestrictions $restrictions): StreamedResponse
    {
        abort_unless($restrictions->canAccessRecording($recording), 404);
        $filename = Str::slug($recording->title) ?: 'recording';

        return $audio->downloadWav($recording->audio_path, $recording->audio_type, $filename.'.wav');
    }

    public function download(Recording $recording, AudioStorage $audio, CopyrightAudioRestrictions $restrictions): StreamedResponse
    {
        abort_unless($restrictions->canAccessRecording($recording), 404);
        $filename = Str::slug($recording->title) ?: 'recording';

        return $audio->downloadSource($recording->audio_path, $recording->audio_type, $filename);
    }
}
