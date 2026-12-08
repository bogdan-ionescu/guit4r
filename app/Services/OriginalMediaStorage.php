<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\FilesystemException;
use RuntimeException;

class OriginalMediaStorage
{
    public function store(string $path, UploadedFile $upload): void
    {
        $original = 'originals/'.$path;
        $stored = Storage::disk('local')->putFileAs(
            dirname($original), $upload, basename($original), ['visibility' => 'private'],
        );
        abort_unless(is_string($stored), 503, 'The original upload could not be stored.');
    }

    public function delete(string $path): void
    {
        try {
            if (! Storage::disk('local')->delete('originals/'.$path)) {
                report(new RuntimeException('An original upload could not be removed.'));
            }
        } catch (FilesystemException $exception) {
            report($exception);
        }
    }
}
