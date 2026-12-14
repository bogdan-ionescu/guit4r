<?php

namespace Tests\Feature;

use App\Mail\BattleUploadMail;
use App\Models\Battle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class BattleUploadMailTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    public function test_each_published_take_emails_the_other_player_and_rejected_retries_do_not(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.default'));
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $battle = Battle::issue($challenger->id, $opponent->id);
        $url = route('battles.show', $battle, absolute: false);
        $this->actingAs($opponent)->postJson($url.'/accept')->assertOk();

        foreach ([[$challenger, $opponent, 1], [$opponent, $challenger, 1],
            [$challenger, $opponent, 2], [$opponent, $challenger, 2]] as $index => [$player, $recipient, $round]) {
            $upload = fn () => ['round' => $round, 'audio' => $this->wavUpload(10 + $index)];
            $headers = ['Accept' => 'application/json'];
            $this->actingAs($player)->post($url.'/submissions', $upload(), $headers)->assertCreated();
            $mail = Mail::sent(BattleUploadMail::class)->last();
            $this->assertNotNull($mail);
            $this->assertTrue($mail->hasTo($recipient->email));
            $this->assertFalse($mail->hasTo($player->email));
            $this->assertSame($battle->shareUrl(), $mail->link);
            $mail->assertSeeInHtml('@'.$player->username);
            $mail->assertSeeInText($battle->shareUrl());

            $this->post($url.'/submissions', $upload(), $headers)->assertConflict();
            Mail::assertSentCount($index + 1);
            $this->assertSame(intdiv($index, 2) + 1, $recipient->unreadNotifications()->count());
        }

        $mail->assertSeeInHtml('Voting is now open');
    }

    public function test_a_mail_failure_does_not_undo_a_published_take(): void
    {
        Storage::fake(config('filesystems.default'));
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $battle = Battle::issue($challenger->id, $opponent->id);
        $url = route('battles.show', $battle, absolute: false);
        $this->actingAs($opponent)->postJson($url.'/accept')->assertOk();
        Mail::shouldReceive('to')->with($opponent->email)->once()
            ->andThrow(new \RuntimeException('Mail transport unavailable'));

        $this->actingAs($challenger)->post($url.'/submissions', [
            'round' => 1,
            'audio' => $this->wavUpload(10),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->getJson($url)->assertJsonCount(1, 'data.submissions')
            ->assertJsonPath('data.next_turn.guitarist_id', $opponent->id);
    }
}
