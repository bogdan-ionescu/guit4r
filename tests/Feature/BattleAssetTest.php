<?php

namespace Tests\Feature;

use App\Mail\BattleUploadMail;
use App\Models\Battle;
use App\Models\User;
use DOMDocument;
use DOMXPath;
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
        $this->assertSame('New shared audio', $opponent->unreadNotifications()->sole()->data['title']);
        $mail->assertSeeInText($battle->shareUrl());
        $this->getJson($url)->assertJsonPath('data.status', 'pending')->assertJsonCount(0, 'data.submissions');
        $this->actingAs($opponent)->get($url)->assertOk()
            ->assertSeeText('Shared audio')->assertSeeText('Practice beat')
            ->assertSeeText('Share reference audio')
            ->assertSeeText('These files don’t count as round takes.')
            ->assertSee('src="'.$asset['audio_url'].'"', false)
            ->assertSee('href="'.$asset['download_url'].'"', false);
        $this->get($asset['audio_url'])->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
        $download = $this->get($asset['download_url'])->assertOk()->assertDownload('practice-beat.wav');
        $this->assertSame($this->wavBytes(24), $download->streamedContent());

        $this->postJson($url.'/accept')->assertOk();
        $this->postJson($url.'/comments', ['body' => 'Thanks for the track.'])->assertCreated();
        $this->post($url.'/assets', ['title' => 'Response reference', 'audio' => $this->wavUpload(25)], $headers)
            ->assertCreated();
        Mail::assertSent(BattleUploadMail::class, fn ($mail) => $mail->hasTo($challenger->email));
        Mail::assertSent(BattleUploadMail::class, 2);
        $this->getJson($url)->assertJsonCount(0, 'data.submissions')
            ->assertJsonPath('data.next_turn.guitarist_id', $challenger->id);

        $this->actingAs($spectator);
        foreach (['spectator', 'guest'] as $viewer) {
            if ($viewer === 'guest') {
                Auth::logout();
            }

            $page = $this->get($url)->assertOk()->assertSeeText('Practice beat')
                ->assertDontSeeText('Share reference audio');
            $document = new DOMDocument;
            $document->loadHTML('<?xml encoding="UTF-8">'.$page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $disclosures = $xpath->query('//details[summary[normalize-space(.)="Shared audio"] and not(@open)]');
            $this->assertCount(1, $disclosures, "Shared audio starts collapsed for the {$viewer}.");
            $this->assertCount(1, $xpath->query('.//a[@href="/guitarists/riffmaker" and normalize-space(.)="@riffmaker"]', $disclosures->item(0)));
            $this->assertCount(1, $xpath->query('//section[@aria-labelledby="comments-title"]//a[@href="/guitarists/stringpilot" and normalize-space(.)="@stringpilot"]'));
            $this->assertCount(1, $xpath->query('.//audio[@src="'.$asset['audio_url'].'"]', $disclosures->item(0)));
            $this->assertCount(1, $xpath->query('.//a[@href="'.$asset['download_url'].'"]', $disclosures->item(0)));
            $this->get($asset['audio_url'])->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
            $download = $this->get($asset['download_url'])->assertOk()->assertDownload('practice-beat.wav');
            $this->assertSame($this->wavBytes(24), $download->streamedContent());
        }
        $this->getJson($url)->assertJsonMissingPath('data.assets');
        $this->deleteJson($asset['audio_url'])->assertUnauthorized();
        $this->actingAs($opponent)->deleteJson($asset['audio_url'])->assertForbidden();
        $this->get($url)->assertOk()->assertDontSee('aria-label="Delete Practice beat"', false);
        $this->actingAs($challenger)->get($url)->assertOk()->assertSee('aria-label="Delete Practice beat"', false);

        $sharedAudio = $battle->assets()->where('title', 'Practice beat')->sole();
        $this->post($asset['audio_url'], ['_method' => 'DELETE'], $headers)->assertNoContent();
        Storage::disk()->assertMissing($sharedAudio->audio_path);
        $this->get($asset['audio_url'])->assertNotFound();
        $this->get($asset['download_url'])->assertNotFound();
        $this->get($url)->assertOk()->assertDontSeeText('Practice beat')->assertSeeText('Response reference');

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
