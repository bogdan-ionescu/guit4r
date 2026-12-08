<?php

namespace App\Http\Controllers;

use App\Models\Battle;
use App\Models\BattleAsset;
use App\Services\AudioStorage;
use App\Services\BattleUploadNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class BattleAssetController extends Controller
{
    public function store(Request $request, Battle $battle, AudioStorage $audio, BattleUploadNotifications $notifications): JsonResponse
    {
        $guitaristId = $request->user()->id;
        abort_unless($battle->hasParticipant($guitaristId), 403);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'audio' => AudioStorage::RULES,
        ]);
        $path = null;

        try {
            $asset = DB::transaction(function () use ($battle, $guitaristId, $audio, $data, &$path) {
                $lockedBattle = Battle::lockForMutation($battle->id);
                abort_unless($lockedBattle->allowsAssetUploads(), 409, 'This battle is no longer accepting shared audio.');

                ['path' => $path, 'type' => $type] = $audio->store($data['audio'], 'battle-assets');

                return $lockedBattle->assets()->create([
                    'guitarist_id' => $guitaristId,
                    'title' => $data['title'],
                    'audio_path' => $path,
                    'audio_type' => $type,
                ]);
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                $audio->delete($path);
            }

            throw $exception;
        }

        $notifications->audioShared($battle, $request->user(), $asset->title);

        return response()->json(['data' => $asset->publicData()], 201);
    }

    public function play(Request $request, BattleAsset $asset, AudioStorage $audio): BinaryFileResponse|StreamedResponse
    {
        abort_unless($asset->battle->hasParticipant($request->user()->id), 403);

        return $audio->play($asset->audio_path, $asset->audio_type);
    }

    public function download(Request $request, BattleAsset $asset, AudioStorage $audio): StreamedResponse
    {
        abort_unless($asset->battle->hasParticipant($request->user()->id), 403);
        $filename = Str::slug($asset->title) ?: 'shared-audio';

        return $audio->downloadSource($asset->audio_path, $asset->audio_type, $filename);
    }
}
