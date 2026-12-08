<?php

namespace Tests\Feature;

use App\Mail\BattleChallengeMail;
use App\Mail\InvitationMail;
use App\Models\Battle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GuitaristInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const HTML = ['Accept' => 'text/html'];

    public function test_the_navbar_links_members_to_their_own_invitation_settings(): void
    {
        $this->withoutVite();
        $member = User::factory()->create(['username' => 'fretpilot']);
        $path = '/guitarists/fretpilot/manage?section=invitations';

        $this->get('/battles', self::HTML)->assertOk()->assertDontSee('invitations-nav-link', false);
        $this->actingAs($member)->get('/battles', self::HTML)->assertOk()
            ->assertSee('href="'.$path.'"', false);
        $this->get($path, self::HTML)->assertOk()->assertSeeText('Invite a guitarist');
    }

    public function test_a_guitarist_can_email_and_recover_an_invitation_link(): void
    {
        $this->withoutVite();
        Mail::fake();
        $sender = User::factory()->create(['username' => 'fretpilot']);

        $this->postJson('/invitations', ['email' => 'new@example.test'])->assertUnauthorized();
        $response = $this->invite($sender, 'new@example.test');
        $url = $response->json('data.invitation_url');

        Mail::assertSent(InvitationMail::class, fn ($mail) => $mail->hasTo('new@example.test') && $mail->link === $url && $mail->sender === 'fretpilot');
        $mail = Mail::sent(InvitationMail::class)->first();
        $mail->assertSeeInHtml('You’re invited');
        $mail->assertSeeInHtml('href="'.e($url).'"', false);
        $mail->assertSeeInText($url);
        $this->get('/guitarists/fretpilot/manage?section=invitations', self::HTML)->assertOk()->assertSee($url)->assertSeeText('Copy link');
        $this->get('/guitarists/fretpilot', self::HTML)->assertOk()->assertDontSee($url)->assertDontSee('new@example.test');
        Auth::logout();
        $this->get('/guitarists/fretpilot', self::HTML)->assertOk()->assertDontSee($url)->assertDontSee('new@example.test');
    }

    public function test_signup_requires_a_matching_unused_invitation_and_invalid_submissions_leave_it_available(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['username' => 'fretpilot']);
        $token = $this->token($this->invite($sender, 'new@example.test'));
        Auth::logout();

        $this->register('new-player', 'new@example.test')->assertUnprocessable()->assertJsonValidationErrors('invite');
        $this->register('new-player', 'different@example.test', $token)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->register('fretpilot', 'new@example.test', $token)->assertUnprocessable()->assertJsonValidationErrors('username');
        $this->assertGuest();

        $this->travel(365)->days();
        $this->register('new-player', 'NEW@example.test', $token)->assertCreated();
        $this->assertAuthenticated();
        Auth::logout();
        $this->post('/sign-in', ['email' => 'NEW@example.test', 'password' => 'Fretboard-123!'])->assertRedirect('/battles');
        $this->assertAuthenticated();
        Auth::logout();
        $this->register('another', 'new@example.test', $token)->assertUnprocessable()->assertJsonValidationErrors('invite');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 2);
    }

    public function test_challenging_existing_members_by_username_or_email_sends_the_battle_link(): void
    {
        $this->withoutVite();
        Mail::fake();
        $sender = User::factory()->create(['username' => 'fretpilot']);
        $opponent = User::factory()->create(['username' => 'opponent', 'email' => 'opponent@example.test']);

        foreach ([['opponent_username' => 'opponent'], ['opponent_email' => 'OPPONENT@example.test']] as $challenge) {
            $response = $this->actingAs($sender)->postJson('/battles', $challenge)
                ->assertCreated()->assertJsonPath('data.status', 'pending');
            $battle = $response->json('data.id');
            $url = $response->json('data.battle_url');
            $this->assertDatabaseHas('battles', ['id' => $battle, 'challenged_id' => $opponent->id, 'status' => 'pending']);
            Mail::assertSent(BattleChallengeMail::class, fn ($mail) => $mail->hasTo($opponent->email) && $mail->link === $url);
            $mail = Mail::sent(BattleChallengeMail::class)->last();
            $mail->assertSeeInHtml('You’ve been challenged');
            $mail->assertSeeInHtml('Review the challenge');
            $mail->assertDontSeeInHtml('Create your account');
            $mail->assertSeeInText($url);
            $this->get(parse_url($url, PHP_URL_PATH), self::HTML)->assertOk()->assertSee($url)->assertSeeText('Copy link');
        }

        Mail::assertSentCount(2);
        Mail::assertNotSent(InvitationMail::class);
    }

    public function test_redeeming_a_challenge_invitation_creates_exactly_one_pending_battle(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['username' => 'fretpilot']);
        $response = $this->actingAs($sender)->postJson('/battles', ['opponent_email' => 'new@example.test'])
            ->assertCreated();
        $url = $response->json('data.invitation_url');
        Mail::assertSent(InvitationMail::class, fn ($mail) => $mail->hasTo('new@example.test') && $mail->link === $url
            && $mail->sender === 'fretpilot' && $mail->challenge);
        $mail = Mail::sent(InvitationMail::class)->first();
        $mail->assertSeeInHtml('You’ve been challenged');
        $mail->assertSeeInHtml('href="'.e($url).'"', false);
        $mail->assertSeeInText($url);
        $this->assertDatabaseCount('battles', 0);
        Auth::logout();

        $token = $this->token($response);
        $signup = $this->register('new-player', 'new@example.test', $token)->assertCreated();
        $recipient = Auth::id();
        $battleUrl = parse_url($signup->json('data.battle_url'), PHP_URL_PATH);
        $this->getJson($battleUrl)->assertOk()
            ->assertJsonPath('data.status', 'pending')->assertJsonCount(0, 'data.submissions');
        $this->assertDatabaseHas('battles', ['challenger_id' => $sender->id, 'challenged_id' => $recipient, 'status' => Battle::PENDING]);

        $this->actingAs($sender)->postJson("{$battleUrl}/accept")->assertForbidden();
        $this->actingAs(User::findOrFail($recipient))->postJson("{$battleUrl}/accept")
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
        Auth::logout();
        $this->register('second-account', 'new@example.test', $token)->assertUnprocessable()->assertJsonValidationErrors('invite');
        $this->assertDatabaseCount('battles', 1);
    }

    public function test_the_saved_invitation_link_is_available_if_delivery_fails(): void
    {
        $this->withoutVite();
        $sender = User::factory()->create(['username' => 'fretpilot']);
        Mail::shouldReceive('to')->with('new@example.test')->once()->andThrow(new \RuntimeException('Mail transport unavailable'));

        $url = $this->invite($sender, 'new@example.test')->assertJsonPath('data.mail_sent', false)->json('data.invitation_url');
        $this->get('/guitarists/fretpilot/manage?section=invitations', self::HTML)->assertOk()->assertSee($url);
        Auth::logout();
        $this->get($url, self::HTML)->assertOk()->assertSeeText('Create your account');
    }

    public function test_failed_pending_battle_creation_rolls_back_invitation_redemption_and_signup(): void
    {
        Mail::fake();
        $sender = User::factory()->create(['username' => 'fretpilot']);
        $token = $this->token($this->actingAs($sender)->postJson('/battles', [
            'opponent_email' => 'recipient@example.test',
        ])->assertCreated());
        Auth::logout();

        $event = 'eloquent.creating: '.Battle::class;
        $failCreation = true;
        Event::listen($event, static function () use (&$failCreation) {
            if ($failCreation) {
                throw new \RuntimeException('Battle storage unavailable');
            }
        });
        try {
            $this->register('new-player', 'recipient@example.test', $token)->assertServerError();
        } finally {
            $failCreation = false;
        }

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('battles', 0);
        $this->assertDatabaseHas('invitations', ['email' => 'recipient@example.test', 'redeemed_by_id' => null]);
        $this->register('new-player', 'recipient@example.test', $token)->assertCreated();
        $this->assertDatabaseCount('battles', 1);
    }

    public function test_public_attribution_links_remain_navigable_through_a_deleted_profile(): void
    {
        $this->withoutVite();
        Mail::fake();
        $root = User::factory()->create(['username' => 'fretpilot']);
        $incoming = $this->token($this->invite($root, 'middle@example.test'));
        Auth::logout();
        $this->register('middle', 'middle@example.test', $incoming)->assertCreated();
        $middle = Auth::user();
        $outgoing = $this->token($this->invite($middle, 'guest@example.test'));
        Auth::logout();
        $this->register('guest-player', 'guest@example.test', $outgoing)->assertCreated();
        Auth::logout();

        $this->get('/guitarists/guest-player', self::HTML)->assertOk()->assertSeeText('Invited by @middle')
            ->assertSee('href="/guitarists/middle"', false);
        $this->actingAs($middle)->deleteJson('/guitarists/middle')->assertNoContent();

        $deleted = $this->get('/guitarists/middle', self::HTML)->assertOk()->assertSeeText('Deleted')
            ->assertSee('href="/guitarists/fretpilot"', false)
            ->assertSee('href="/guitarists/guest-player"', false);
        $data = $this->getJson('/guitarists/middle')->assertOk()
            ->assertJsonPath('data.deleted', true)
            ->assertJsonPath('data.invited_by.username', 'fretpilot')
            ->assertJsonPath('data.invitations.0.username', 'guest-player');
        foreach ([$deleted, $data] as $response) {
            $response->assertDontSee($incoming)->assertDontSee($outgoing)
                ->assertDontSee('middle@example.test')->assertDontSee('guest@example.test');
        }

        $this->get('/guitarists/fretpilot', self::HTML)->assertOk()->assertSee('href="/guitarists/middle"', false);
        $this->get('/guitarists/guest-player', self::HTML)->assertOk()->assertSeeText('Invited by @middle');
    }

    private function invite(User $sender, string $email): TestResponse
    {
        return $this->actingAs($sender)->postJson('/invitations', ['email' => $email])->assertCreated();
    }

    private function token(TestResponse $response): string
    {
        parse_str(parse_url($response->json('data.invitation_url'), PHP_URL_QUERY), $query);

        return $query['invite'];
    }

    private function register(string $username, string $email, ?string $token = null): TestResponse
    {
        return $this->postJson('/register', [
            'username' => $username,
            'email' => $email,
            'password' => 'Fretboard-123!',
            'password_confirmation' => 'Fretboard-123!',
            'invite' => $token,
        ]);
    }
}
