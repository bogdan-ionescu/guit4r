<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use League\Flysystem\FilesystemException;
use League\Flysystem\Local\LocalFilesystemAdapter;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

class AudioStorage
{
    public const MAX_FILE_SIZE_KILOBYTES = 102400;

    public const RULES = ['required', 'file', 'mimetypes:audio/*', 'max:'.self::MAX_FILE_SIZE_KILOBYTES];

    private const WAV_TYPES = ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'];

    public function __construct(private OriginalMediaStorage $originals) {}

    /** @return array{path: string, type: string} */
    public function store(UploadedFile $audio, string $directory): array
    {
        $type = $audio->getMimeType();
        if (in_array($type, self::WAV_TYPES, true)) {
            return ['path' => $this->storeMp3($audio, $directory), 'type' => 'audio/mpeg'];
        }

        $path = $audio->store($directory, ['visibility' => 'private']);
        abort_unless(is_string($path), 503, 'The audio could not be stored.');

        return ['path' => $path, 'type' => $type];
    }

    private function storeMp3(UploadedFile $audio, string $directory): string
    {
        $binary = config('media.lame_binary');
        $encoder = str_contains($binary, DIRECTORY_SEPARATOR)
            ? $binary
            : (new ExecutableFinder)->find($binary);
        abort_unless($encoder && is_executable($encoder), 503, 'WAV conversion is temporarily unavailable.');

        $output = tempnam(sys_get_temp_dir(), 'guit4r-mp3-');
        abort_unless(is_string($output), 503, 'The audio could not be prepared for conversion.');
        try {
            $process = new Process([$encoder, '--silent', '-V', '2', $audio->getPathname(), $output], timeout: 30);
            try {
                $process->run();
            } catch (ProcessException $exception) {
                report($exception);
                abort(503, 'WAV conversion is temporarily unavailable.');
            }

            if (! $process->isSuccessful() || (new \finfo(FILEINFO_MIME_TYPE))->file($output) !== 'audio/mpeg') {
                throw ValidationException::withMessages(['audio' => 'This WAV could not be converted. Export it as PCM WAV or upload an MP3.']);
            }

            $path = $directory.'/'.Str::uuid().'.mp3';
            $stream = fopen($output, 'rb');
            abort_unless(is_resource($stream), 503, 'The converted audio could not be read.');
            try {
                $this->originals->store($this->wavPath($path), $audio);
                abort_unless(Storage::disk()->put($path, $stream, ['visibility' => 'private']), 503, 'The converted audio could not be stored.');
            } catch (Throwable $exception) {
                $this->delete($path);
                throw $exception;
            } finally {
                fclose($stream);
            }

            return $path;
        } finally {
            unlink($output);
        }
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

    public function hasOriginalWav(string $path, string $type): bool
    {
        [$disk, $source] = $this->wavSource($path, $type);

        return $source !== null && $disk->exists($source);
    }

    public function downloadWav(string $path, string $type, string $filename): StreamedResponse
    {
        [$disk, $source] = $this->wavSource($path, $type);
        abort_unless($source !== null && $disk->exists($source), 404);

        return $disk->download($source, $filename, [
            'Content-Type' => 'audio/wav',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadSource(string $path, string $type, string $name): StreamedResponse
    {
        if ($this->hasOriginalWav($path, $type)) {
            return $this->downloadWav($path, $type, $name.'.wav');
        }

        $disk = Storage::disk();
        abort_unless($disk->exists($path), 404);
        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $disk->download($path, $extension === '' ? $name : $name.'.'.$extension, [
            'Content-Type' => $type,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function wavSource(string $path, string $type): array
    {
        if (in_array($type, self::WAV_TYPES, true)) {
            return [Storage::disk(), $path];
        }

        return [Storage::disk('local'), str_ends_with($path, '.mp3') ? 'originals/'.$this->wavPath($path) : null];
    }

    private function wavPath(string $mp3): string
    {
        return Str::beforeLast($mp3, '.mp3').'.wav';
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

        foreach ((array) $paths as $path) {
            if (str_ends_with($path, '.mp3')) {
                $this->originals->delete($this->wavPath($path));
            }
        }
    }
}
