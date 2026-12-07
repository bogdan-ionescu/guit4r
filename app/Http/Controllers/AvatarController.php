<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AvatarStorage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class AvatarController extends Controller
{
    public function store(Request $request, User $guitarist, AvatarStorage $avatars): Response
    {
        $data = $request->validate([
            'avatar' => ['bail', 'required', 'file', 'max:5120', 'mimetypes:image/jpeg,image/png,image/webp'],
        ], [
            'avatar.max' => 'The profile photo must be 5 MB or smaller.',
        ]);

        $photo = $data['avatar'];
        $path = null;
        try {
            $previous = DB::transaction(function () use ($guitarist, $photo, $avatars, &$path) {
                $owner = User::lockForMutation($guitarist->id);
                $previous = $owner->avatar_path;
                $path = $avatars->store($photo);
                $owner->avatar_path = $path;
                $owner->avatar_mime_type = $photo->getMimeType();
                $owner->save();

                return $previous;
            });
        } catch (Throwable $exception) {
            $avatars->delete($path);
            throw $exception;
        }

        $avatars->delete($previous);

        return response()->noContent();
    }

    public function destroy(User $guitarist, AvatarStorage $avatars): Response
    {
        $previous = DB::transaction(function () use ($guitarist) {
            $owner = User::lockForMutation($guitarist->id);
            $previous = $owner->avatar_path;
            $owner->avatar_path = null;
            $owner->avatar_mime_type = null;
            $owner->save();

            return $previous;
        });

        $avatars->delete($previous);

        return response()->noContent();
    }

    public function show(User $guitarist, string $image): StreamedResponse
    {
        $path = $guitarist->avatar_path;
        $disk = Storage::disk();
        abort_unless($path && basename($path) === $image && $disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Content-Type' => $guitarist->avatar_mime_type,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
