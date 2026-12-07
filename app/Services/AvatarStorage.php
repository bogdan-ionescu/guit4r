<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use RuntimeException;

class AvatarStorage
{
    public function store(UploadedFile $photo): string
    {
        $path = $photo->store('avatars', ['visibility' => 'private']);
        abort_unless(is_string($path), 503, 'The profile photo could not be stored.');

        return $path;
    }

    public function delete(?string $path): void
    {
        if ($path === null) {
            return;
        }

        try {
            if (! Storage::disk()->delete($path)) {
                report(new RuntimeException('An old profile photo could not be removed.'));
            }
        } catch (FilesystemException $exception) {
            report($exception);
        }
    }
}
