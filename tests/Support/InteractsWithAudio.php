<?php

namespace Tests\Support;

use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

trait InteractsWithAudio
{
    private function wavUpload(int $sample): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('take.wav', $this->wavBytes($sample));
    }

    private function wavBytes(int $sample): string
    {
        // Short mono PCM WAV with a different sample value for each take.
        $samples = str_repeat(pack('v', $sample), 800);

        return pack('a4Va4a4VvvVVvva4V', 'RIFF', 36 + strlen($samples), 'WAVE',
            'fmt ', 16, 1, 1, 8000, 16000, 2, 16, 'data', strlen($samples)).$samples;
    }

    private function assertPlayableAudio(string $mediaUrl, int $sample): void
    {
        $this->assertGuest();

        $response = $this->get($mediaUrl)->assertOk();
        $this->assertStringStartsWith('audio/', (string) $response->headers->get('Content-Type'));

        $bytes = $response->baseResponse instanceof BinaryFileResponse
            || $response->baseResponse instanceof StreamedResponse
            ? $response->streamedContent()
            : $response->getContent();

        $this->assertSame($this->wavBytes($sample), $bytes, 'The media URL must serve the original take.');
    }
}
