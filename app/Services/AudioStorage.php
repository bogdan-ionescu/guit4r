<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AudioStorage
{
    public const RULES = ['required', 'file', 'mimetypes:audio/*', 'max:20480'];

    public function store(UploadedFile $audio, string $directory): string
    {
        $path = $audio->store($directory, ['visibility' => 'private']);
        abort_unless(is_string($path), 503, 'The audio could not be stored.');

        return $path;
    }

    public function play(string $path, string $type): StreamedResponse
    {
        $disk = Storage::disk();
        abort_unless($disk->exists($path), 404);

        return $disk->response($path, headers: [
            'Content-Type' => $type,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function delete(string|array $paths): void
    {
        try {
            if (! Storage::disk()->delete($paths)) {
                report(new RuntimeException('Stored audio could not be removed.'));
            }
        } catch (FilesystemException $exception) {
            report($exception);
        }
    }
}
