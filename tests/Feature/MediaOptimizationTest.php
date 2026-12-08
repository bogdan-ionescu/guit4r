<?php

namespace Tests\Feature;

use App\Models\Battle;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class MediaOptimizationTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    public function test_a_large_avatar_is_resized_and_the_smaller_image_is_publicly_served(): void
    {
        $disk = Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $image = imagecreatetruecolor(1024, 768);
        for ($stripe = 0; $stripe < 64; $stripe++) {
            $color = imagecolorallocate($image, $stripe * 4, 128, 255 - $stripe * 4);
            imagefilledrectangle($image, $stripe * 16, 0, $stripe * 16 + 15, 767, $color);
        }
        ob_start();
        imagepng($image);
        $original = ob_get_clean();

        $this->actingAs($owner)->post('/guitarists/fretpilot/avatar', [
            'avatar' => UploadedFile::fake()->createWithContent('avatar.png', $original),
        ], ['Accept' => 'application/json'])->assertNoContent();

        Auth::logout();
        $url = $this->getJson('/guitarists/fretpilot')->assertOk()->json('data.avatar_url');
        $response = $this->get($url)->assertOk();
        $bytes = $response->streamedContent();
        $dimensions = getimagesizefromstring($bytes);
        $this->assertIsArray($dimensions);
        $this->assertLessThanOrEqual(512, max($dimensions[0], $dimensions[1]));
        $this->assertSame($dimensions['mime'], $response->headers->get('Content-Type'));
        $this->assertLessThan(strlen($original), strlen($bytes));
        $avatarPath = $owner->fresh()->avatar_path;
        $this->assertSame($disk->get($avatarPath), $bytes);
        $this->assertOriginalIsRetained($disk, $avatarPath, $original);
    }

    public function test_a_standalone_wav_is_stored_and_served_as_mp3(): void
    {
        $disk = Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);

        $response = $this->actingAs($owner)->post('/guitarists/fretpilot/recordings', [
            'title' => 'WAV original',
            'audio' => $this->wavUpload(1200),
        ], ['Accept' => 'application/json'])->assertCreated();
        $recording = $owner->recordings()->sole();

        $this->assertPublicMp3($this->publicMedia($response), $disk->get($recording->audio_path));
        $this->assertOriginalIsRetained($disk, $recording->audio_path, $this->wavBytes(1200));
        $downloadUrl = $response->json('data.audio_url').'/original';
        $this->withoutVite()->get('/guitarists/fretpilot')->assertOk()->assertSee('href="'.$downloadUrl.'"', false);
        $download = $this->get($downloadUrl)->assertOk()->assertDownload('wav-original.wav')->assertHeader('Content-Type', 'audio/wav');
        $this->assertSame($this->wavBytes(1200), $download->streamedContent());
        $this->actingAs($owner)->deleteJson("/guitarists/fretpilot/recordings/{$recording->id}")->assertNoContent();
        $this->assertSame([], $disk->allFiles());
        $this->get($downloadUrl)->assertNotFound();
    }

    public function test_a_battle_wav_is_stored_and_served_as_mp3(): void
    {
        $disk = Storage::fake(config('filesystems.default'));
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $battle = Battle::issue($challenger->id, $opponent->id);
        $this->actingAs($opponent)->postJson("/battles/{$battle->id}/accept")->assertOk();

        $encoder = config('media.lame_binary');
        config(['media.lame_binary' => base_path('missing-lame-binary')]);
        $this->actingAs($challenger)->post("/battles/{$battle->id}/submissions", [
            'round' => 1,
            'audio' => $this->wavUpload(2400),
        ], ['Accept' => 'application/json'])->assertServiceUnavailable();
        $this->assertSame([], $disk->allFiles());
        $this->assertDatabaseCount('battle_submissions', 0);
        config(['media.lame_binary' => $encoder]);

        $response = $this->actingAs($challenger)->post("/battles/{$battle->id}/submissions", [
            'round' => 1,
            'audio' => $this->wavUpload(2400),
        ], ['Accept' => 'application/json'])->assertCreated();
        $submission = $battle->submissions()->sole();

        $this->assertPublicMp3($this->publicMedia($response), $disk->get($submission->audio_path));
        $this->getJson("/battles/{$battle->id}")->assertJsonPath('data.next_turn.guitarist_id', $opponent->id);
        $this->assertOriginalIsRetained($disk, $submission->audio_path, $this->wavBytes(2400));
        $downloadUrl = $response->json('data.audio_url').'/original';
        $this->withoutVite()->get(route('battles.show', $battle))->assertOk()->assertSee('href="'.$downloadUrl.'"', false);
        $download = $this->get($downloadUrl)->assertOk()->assertDownload('take-1.wav')->assertHeader('Content-Type', 'audio/wav');
        $this->assertSame($this->wavBytes(2400), $download->streamedContent());

        $original = $disk->allFiles('originals/battle-submissions')[0];
        $disk->delete($original);
        $this->get($downloadUrl)->assertNotFound();
        $this->get(route('battles.show', $battle))->assertOk()->assertDontSee('href="'.$downloadUrl.'"', false);
    }

    private function assertOriginalIsRetained(FilesystemAdapter $disk, string $optimizedPath, string $originalBytes): void
    {
        $originals = array_values(array_diff($disk->allFiles(), [$optimizedPath]));
        $this->assertCount(1, $originals, 'The upload must retain a separate original alongside the optimized file.');
        $this->assertSame($originalBytes, $disk->get($originals[0]));
        $this->assertSame('private', $disk->getVisibility($originals[0]));
    }

    private function publicMedia(TestResponse $upload): TestResponse
    {
        Auth::logout();

        return $this->get($upload->json('data.audio_url'))->assertOk();
    }

    private function assertPublicMp3(TestResponse $response, string $storedBytes): void
    {
        $response->assertHeader('Content-Type', 'audio/mpeg');
        $bytes = $response->streamedContent();
        $this->assertSame($storedBytes, $bytes);
        $this->assertSame('audio/mpeg', (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes));
    }
}
