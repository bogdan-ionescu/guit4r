<?php

namespace App\Http\Controllers;

use App\Models\Recording;
use App\Models\User;
use App\Services\AudioStorage;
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
        'tuning' => ['nullable', 'string', 'max:100'],
        'gear' => ['nullable', 'string', 'max:200'],
    ];

    public function store(Request $request, User $guitarist, AudioStorage $audio, ProfileActivityNotifications $activity): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'audio' => AudioStorage::RULES,
        ] + self::METADATA_RULES);
        $path = null;

        try {
            $recording = DB::transaction(function () use ($guitarist, $data, $audio, &$path) {
                $owner = User::lockForMutation($guitarist->id);
                ['path' => $path, 'type' => $type] = $audio->store($data['audio'], 'recordings');

                return $owner->recordings()->create(Arr::except($data, 'audio') + [
                    'audio_path' => $path,
                    'audio_type' => $type,
                ]);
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

    public function update(Request $request, User $guitarist, int $recording): JsonResponse
    {
        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
        ] + self::METADATA_RULES);

        $updated = DB::transaction(function () use ($guitarist, $recording, $data) {
            $owner = User::lockForMutation($guitarist->id);
            $model = $owner->recordings()->findOrFail($recording);
            $model->update($data);

            return $model;
        });

        return response()->json(['data' => $updated->publicData()]);
    }

    public function destroy(User $guitarist, int $recording, AudioStorage $audio): Response
    {
        $path = DB::transaction(function () use ($guitarist, $recording) {
            $owner = User::lockForMutation($guitarist->id);
            $model = $owner->recordings()->findOrFail($recording);
            $model->delete();

            return $model->audio_path;
        });

        $audio->delete($path);

        return response()->noContent();
    }

    public function recordPlay(Recording $recording): Response
    {
        abort_unless($recording->owner()->exists(), 404);

        Recording::whereKey($recording->id)->toBase()->increment('play_count');

        return response()->noContent();
    }

    public function show(Recording $recording, AudioStorage $audio): BinaryFileResponse|StreamedResponse
    {
        abort_unless($recording->owner()->exists(), 404);

        return $audio->play($recording->audio_path, $recording->audio_type);
    }

    public function downloadOriginal(Recording $recording, AudioStorage $audio): StreamedResponse
    {
        abort_unless($recording->owner()->exists(), 404);
        $filename = Str::slug($recording->title) ?: 'recording';

        return $audio->downloadWav($recording->audio_path, $recording->audio_type, $filename.'.wav');
    }
}
