<?php

namespace Tests\Feature;

use App\Mail\BattleUploadMail;
use App\Models\Battle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class BattleAssetTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    public function test_battle_participants_can_share_audio_without_consuming_a_turn(): void
    {
        $this->withoutVite();
        Mail::fake();
        Storage::fake(config('filesystems.default'));
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $spectator = User::factory()->create(['username' => 'listener']);
        $battle = Battle::issue($challenger->id, $opponent->id);
        $url = route('battles.show', $battle, absolute: false);
        $upload = fn () => ['title' => 'Practice beat', 'audio' => $this->wavUpload(24)];
        $headers = ['Accept' => 'application/json'];

        $this->post($url.'/assets', $upload(), $headers)->assertUnauthorized();
        $this->actingAs($spectator)->post($url.'/assets', $upload(), $headers)->assertForbidden();
        Mail::assertNothingSent();

        $asset = $this->actingAs($challenger)->post($url.'/assets', $upload(), $headers)
            ->assertCreated()->json('data');
        Mail::assertSent(BattleUploadMail::class, fn ($mail) => $mail->hasTo($opponent->email) && $mail->link === $battle->shareUrl());
        $mail = Mail::sent(BattleUploadMail::class)->first();
        $mail->assertSeeInHtml('Practice beat');
        $mail->assertSeeInText($battle->shareUrl());
        $this->getJson($url)->assertJsonPath('data.status', 'pending')->assertJsonCount(0, 'data.submissions');
        $this->actingAs($opponent)->get($url)->assertOk()
            ->assertSeeText('Shared audio')->assertSeeText('Practice beat')
            ->assertSee('src="'.$asset['audio_url'].'"', false)
            ->assertSee('href="'.$asset['download_url'].'"', false);
        $this->get($asset['audio_url'])->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
        $download = $this->get($asset['download_url'])->assertOk()->assertDownload('practice-beat.wav');
        $this->assertSame($this->wavBytes(24), $download->streamedContent());

        $this->postJson($url.'/accept')->assertOk();
        $this->post($url.'/assets', ['title' => 'Response reference', 'audio' => $this->wavUpload(25)], $headers)
            ->assertCreated();
        Mail::assertSent(BattleUploadMail::class, fn ($mail) => $mail->hasTo($challenger->email));
        Mail::assertSentCount(2);
        $this->getJson($url)->assertJsonCount(0, 'data.submissions')
            ->assertJsonPath('data.next_turn.guitarist_id', $challenger->id);

        $this->actingAs($spectator)->get($url)->assertOk()->assertDontSeeText('Practice beat');
        $this->get($asset['audio_url'], $headers)->assertForbidden();
        $this->get($asset['download_url'], $headers)->assertForbidden();
        Auth::logout();
        $this->get($url)->assertOk()->assertDontSeeText('Shared audio');
        $this->getJson($url)->assertJsonMissingPath('data.assets');
        $this->get($asset['audio_url'], $headers)->assertUnauthorized();
        $this->get($asset['download_url'], $headers)->assertUnauthorized();
    }

    public function test_declined_challenges_reject_new_assets_and_invalid_uploads_leave_no_file(): void
    {
        $disk = Storage::fake(config('filesystems.default'));
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $battle = Battle::issue($challenger->id, $opponent->id);
        $url = route('battles.show', $battle, absolute: false);
        $headers = ['Accept' => 'application/json'];

        $this->actingAs($challenger)->post($url.'/assets', ['title' => 'Beat'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('audio');
        $this->actingAs($opponent)->postJson($url.'/decline')->assertOk();
        $this->post($url.'/assets', ['title' => 'Late beat', 'audio' => $this->wavUpload(24)], $headers)
            ->assertConflict();
        $this->assertSame([], $disk->allFiles());
    }
}
