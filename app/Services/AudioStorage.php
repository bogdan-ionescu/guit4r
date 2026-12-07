<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use League\Flysystem\Local\LocalFilesystemAdapter;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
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

    public function play(string $path, string $type): BinaryFileResponse|StreamedResponse
    {
        $disk = Storage::disk();
        abort_unless($disk->exists($path), 404);

        $headers = [
            'Content-Type' => $type,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($disk->getAdapter() instanceof LocalFilesystemAdapter) {
            return response()->file($disk->path($path), $headers);
        }

        return $disk->response($path, headers: $headers);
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
