<?php

namespace Tests\Feature;

use App\Mail\BattleChallengeMail;
use App\Mail\InvitationMail;
use App\Models\Battle;
use App\Models\BattleBallot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class PendingMembershipTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    public function test_uninvited_signup_can_prepare_a_profile_but_cannot_participate(): void
    {
        $this->withoutVite();
        Storage::fake(config('filesystems.default'));
        $member = User::factory()->create(['username' => 'member']);
        $opponent = User::factory()->create(['username' => 'opponent']);
        $battle = Battle::create([
            'challenger_id' => $member->id,
            'challenged_id' => $opponent->id,
            'status' => Battle::VOTING,
            'voting_ends_at' => now()->addDay(),
        ]);

        $this->get('/sign-up')->assertOk()->assertSeeText('Create account');
        $this->postJson('/register', [
            'username' => 'new-player',
            'email' => 'player@example.test',
            'password' => 'Fretboard-123!',
            'password_confirmation' => 'Fretboard-123!',
            'membership_pending' => false,
        ])->assertCreated()->assertJsonPath('data.membership_pending', true);

        $this->patchJson('/new-player', ['bio' => 'Learning blues'])->assertNoContent();
        $this->post('/new-player/avatar', [
            'avatar' => UploadedFile::fake()->image('photo.png'),
        ], ['Accept' => 'application/json'])->assertSuccessful();
        $this->post('/new-player/recordings', [
            'title' => 'Practice take',
            'audio' => $this->wavUpload(21),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->getJson('/new-player')->assertOk()
            ->assertJsonPath('data.bio', 'Learning blues')
            ->assertJsonPath('data.recordings.0.title', 'Practice take')
            ->assertJsonPath('data.membership_pending', true);
        $this->get('/new-player', ['Accept' => 'text/html'])->assertOk()
            ->assertSeeText('Share your profile link with a GUIT4R member.');
        $this->get('/members')->assertOk()->assertSeeText('1 more guitarist waiting for an invitation')
            ->assertDontSee('<strong>@new-player</strong>', false);

        $this->postJson('/battles', ['opponent_username' => 'member'])->assertForbidden();
        $votes = route('battles.votes', $battle, absolute: false);
        $ballot = ['skills' => array_fill_keys(BattleBallot::SKILLS, [$member->id => 4, $opponent->id => 3])];
        $this->get(route('battles.show', $battle), ['Accept' => 'text/html'])->assertOk()
            ->assertDontSeeText('Submit ballot');
        $this->postJson($votes, $ballot)->assertForbidden();
        $this->postJson('/invitations', ['email' => 'someone@example.test'])->assertForbidden();
        $this->postJson('/member/invite')->assertForbidden();

        $pending = auth()->user();
        Mail::fake();
        $this->actingAs($member)->postJson('/new-player/invite')->assertCreated();
        $this->actingAs($pending->fresh())->postJson($votes, $ballot)->assertCreated();
    }

    #[TestWith(['/invitations', ['email' => 'PLAYER@example.test'], false])]
    #[TestWith(['/new-player/invite', [], false])]
    #[TestWith(['/battles', ['opponent_username' => 'new-player'], true])]
    #[TestWith(['/battles', ['opponent_email' => 'PLAYER@example.test'], true])]
    public function test_members_can_activate_a_pending_guitarist(string $path, array $payload, bool $challenge): void
    {
        $this->withoutVite();
        Mail::fake();
        $member = User::factory()->create(['username' => 'member']);
        $pending = User::factory()->create(['username' => 'new-player', 'email' => 'player@example.test']);
        $pending->membership_pending = true;
        $pending->save();

        $this->actingAs($member)->get('/new-player', ['Accept' => 'text/html'])->assertOk()
            ->assertSeeText('Membership pending.')
            ->assertSeeText('Invite or challenge this guitarist to activate their membership.')
            ->assertSeeInOrder(['>Follow</button>', '>Invite</button>', '>Challenge</a>'], false);
        $response = $this->postJson($path, $payload)->assertCreated()->assertJsonPath('data.mail_sent', true);
        $mail = $challenge
            ? Mail::sent(BattleChallengeMail::class)->sole()
            : Mail::sent(InvitationMail::class)->sole();
        $link = $challenge ? $response->json('data.battle_url') : rtrim(config('app.url'), '/').'/new-player';
        $copy = $challenge ? 'This challenge also activates your membership.' : 'Your membership is active.';
        $mail->assertTo($pending->email)
            ->assertHasSubject($challenge ? 'A GUIT4R battle challenge' : 'Your GUIT4R membership is active')
            ->assertSeeInHtml($copy)
            ->assertSeeInHtml('href="'.e($link).'"', false)
            ->assertSeeInText($copy)
            ->assertSeeInText($link)
            ->assertDontSeeInHtml('Create your account');
        $this->assertDatabaseHas('invitations', [
            'sender_id' => $member->id,
            'redeemed_by_id' => $pending->id,
            'challenge' => $challenge,
        ]);
        $this->assertNotNull($pending->receivedInvitation()->firstOrFail()->redeemed_at);
        $this->assertDatabaseCount('battles', (int) $challenge);
        $this->getJson('/new-player')->assertOk()
            ->assertJsonPath('data.membership_pending', false)
            ->assertJsonPath('data.invited_by.username', 'member');
        $this->get('/members')->assertOk()->assertSeeText('@new-player')->assertDontSeeText('in line to join');

        $this->postJson('/new-player/invite')->assertOk()->assertJsonPath('data.activated', false);
        $this->assertDatabaseCount('invitations', 1);
        $this->actingAs($pending->fresh())->postJson('/battles', ['opponent_username' => 'member'])->assertCreated();
    }
}
