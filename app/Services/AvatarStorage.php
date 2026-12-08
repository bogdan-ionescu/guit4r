<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use RuntimeException;
use Throwable;

class AvatarStorage
{
    private const MAX_EDGE = 512;

    public function __construct(private OriginalMediaStorage $originals) {}

    public function store(UploadedFile $photo): string
    {
        $original = $photo->getContent();
        $size = @getimagesizefromstring($original);
        if ($size === false || $size[0] * $size[1] > 24_000_000) {
            throw ValidationException::withMessages(['avatar' => 'Choose a valid image with at most 24 megapixels.']);
        }

        abort_unless(extension_loaded('gd'), 503, 'Profile photo processing is unavailable.');
        $image = @imagecreatefromstring($original);
        if ($image === false) {
            throw ValidationException::withMessages(['avatar' => 'The profile photo could not be decoded.']);
        }

        [$width, $height] = $size;
        $edge = max($width, $height);
        if ($edge > self::MAX_EDGE) {
            $scale = self::MAX_EDGE / $edge;
            $scaledWidth = max(1, (int) round($width * $scale));
            $scaledHeight = max(1, (int) round($height * $scale));
            $scaled = imagecreatetruecolor($scaledWidth, $scaledHeight);
            abort_if($scaled === false, 503, 'The profile photo could not be resized.');
            imagealphablending($scaled, false);
            imagecopyresampled($scaled, $image, 0, 0, 0, 0, $scaledWidth, $scaledHeight, $width, $height);
            $image = $scaled;
        }

        imagesavealpha($image, true);
        ob_start();
        try {
            $encoded = match ($size['mime']) {
                'image/jpeg' => imagejpeg($image, null, 82),
                'image/png' => imagepng($image, null, 9),
                'image/webp' => imagewebp($image, null, 82),
            };
            $optimized = ob_get_contents();
        } finally {
            ob_end_clean();
        }

        abort_unless($encoded && is_string($optimized) && $optimized !== '', 503, 'The profile photo could not be encoded.');
        $contents = $edge <= self::MAX_EDGE && strlen($original) <= strlen($optimized) ? $original : $optimized;
        $path = 'avatars/'.Str::uuid().'.'.$photo->extension();
        try {
            $this->originals->store($path, $photo);
            abort_unless(Storage::disk()->put($path, $contents, ['visibility' => 'private']), 503, 'The profile photo could not be stored.');
        } catch (Throwable $exception) {
            $this->delete($path);
            throw $exception;
        }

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

        $this->originals->delete($path);
    }
}
