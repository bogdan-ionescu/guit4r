<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Process\Process;

trait InteractsWithAudio
{
    private function wavUpload(int $sample): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('take.wav', $this->wavBytes($sample));
    }

    private function wavBytes(int $sample): string
    {
        // Distinct tones remain distinguishable after lossy encoding.
        $samples = '';
        for ($frame = 0; $frame < 1600; $frame++) {
            $samples .= pack('v', (int) (4000 * sin(2 * M_PI * (200 + $sample * 8) * $frame / 8000)));
        }

        return pack('a4Va4a4VvvVVvva4V', 'RIFF', 36 + strlen($samples), 'WAVE',
            'fmt ', 16, 1, 1, 8000, 16000, 2, 16, 'data', strlen($samples)).$samples;
    }

    private function assertPlayableAudio(string $mediaUrl, int $sample, bool $legacyWav = false): void
    {
        $this->assertGuest();

        $response = $this->get($mediaUrl)->assertOk();
        $this->assertStringStartsWith('audio/', (string) $response->headers->get('Content-Type'));

        $bytes = $response->baseResponse instanceof BinaryFileResponse
            || $response->baseResponse instanceof StreamedResponse
            ? $response->streamedContent()
            : $response->getContent();

        $expected = $this->wavBytes($sample);
        if (! $legacyWav) {
            $response->assertHeader('Content-Type', 'audio/mpeg');
            $input = tempnam(sys_get_temp_dir(), 'test-wav-');
            $output = tempnam(sys_get_temp_dir(), 'test-mp3-');
            try {
                file_put_contents($input, $expected);
                (new Process([config('media.lame_binary'), '--silent', '-V', '2', $input, $output]))->mustRun();
                $expected = file_get_contents($output);
            } finally {
                unlink($input);
                unlink($output);
            }
        }
        $this->assertSame($expected, $bytes, 'The media URL must serve the expected take.');
    }
}
