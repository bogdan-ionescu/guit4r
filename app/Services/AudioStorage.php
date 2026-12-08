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
    public const RULES = ['required', 'file', 'mimetypes:audio/*', 'max:20480'];

    public function __construct(private OriginalMediaStorage $originals) {}

    /** @return array{path: string, type: string} */
    public function store(UploadedFile $audio, string $directory): array
    {
        $type = $audio->getMimeType();
        if (in_array($type, ['audio/wav', 'audio/x-wav', 'audio/wave', 'audio/vnd.wave'], true)) {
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
                $this->originals->store(Str::beforeLast($path, '.mp3').'.wav', $audio);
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
                $this->originals->delete(Str::beforeLast($path, '.mp3').'.wav');
            }
        }
    }
}
