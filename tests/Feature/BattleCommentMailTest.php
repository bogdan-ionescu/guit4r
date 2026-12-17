<?php

namespace Tests\Feature;

use App\Mail\BattleCommentMail;
use App\Models\Battle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BattleCommentMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_comments_notify_the_players_except_the_author(): void
    {
        Mail::fake();
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $spectator = User::factory()->create(['username' => 'listener']);
        $battle = Battle::issue($challenger->id, $opponent->id);
        $url = route('battles.show', $battle, absolute: false).'/comments';

        $this->postJson($url, ['body' => 'Nice take!'])->assertUnauthorized();
        $this->actingAs($spectator)->postJson($url, ['body' => ' '])->assertUnprocessable();
        Mail::assertNothingSent();

        $comment = $this->postJson($url, ['body' => 'Nice take!'])->assertCreated()->json('data');
        $sent = Mail::sent(BattleCommentMail::class);
        $this->assertCount(2, $sent);
        $this->assertEqualsCanonicalizing([$challenger->email, $opponent->email],
            $sent->map(fn (BattleCommentMail $mail) => $mail->to[0]['address'])->all());
        $sent->first()->assertSeeInHtml('@listener');
        $sent->first()->assertSeeInText($battle->shareUrl().'#comment-'.$comment['id']);

        Mail::fake();
        $this->actingAs($challenger)->postJson($url, ['body' => 'Thanks!'])->assertCreated();
        Mail::assertSent(BattleCommentMail::class, fn ($mail) => $mail->hasTo($opponent->email));
        Mail::assertSentCount(1);

        Mail::fake();
        $opponent->delete();
        $this->postJson($url, ['body' => 'One more thought.'])->assertCreated();
        Mail::assertNothingSent();
    }

    public function test_a_mail_failure_does_not_remove_a_comment_or_skip_the_other_recipient(): void
    {
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $opponent = User::factory()->create(['username' => 'stringpilot']);
        $spectator = User::factory()->create(['username' => 'listener']);
        $battle = Battle::issue($challenger->id, $opponent->id);
        $url = route('battles.show', $battle, absolute: false).'/comments';
        Mail::shouldReceive('to')->with($challenger->email)->once()
            ->andThrow(new \RuntimeException('Mail transport unavailable'));
        Mail::shouldReceive('to')->with($opponent->email)->once()->andReturnSelf();
        Mail::shouldReceive('send')->withArgs(fn (BattleCommentMail $mail) => str_starts_with($mail->link, $battle->shareUrl().'#comment-'))->once();

        $this->actingAs($spectator)->postJson($url, ['body' => 'Nice take!'])->assertCreated();
        $this->getJson($url)->assertJsonPath('data.0.body', 'Nice take!');
    }
}
