<?php

namespace Tests\Feature;

use App\Mail\BattleChallengeMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ChallengeAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['opponent_username', 'admin'])]
    #[TestWith(['opponent_email', 'admin@example.test'])]
    public function test_a_member_can_turn_off_incoming_challenges_and_turn_them_back_on(string $field, string $address): void
    {
        $this->withoutVite();
        Mail::fake();
        $owner = User::factory()->create(['username' => 'admin', 'email' => 'admin@example.test']);
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $profile = '/guitarists/admin';
        $challengeLink = 'href="/battles?opponent=admin"';

        $this->actingAs($challenger)->get($profile)->assertOk()->assertSee($challengeLink, false);
        $this->get('/guitarists')->assertOk()->assertSee($challengeLink, false);
        $this->patchJson($profile, ['accepts_challenges' => false])->assertForbidden();

        $this->actingAs($owner)->get($profile.'/manage')->assertOk()->assertSeeText('Battle challenges');
        $this->patchJson($profile, ['accepts_challenges' => 'maybe'])
            ->assertUnprocessable()->assertJsonValidationErrors('accepts_challenges');
        $this->post($profile, ['_method' => 'PATCH', 'accepts_challenges' => '0'], ['Accept' => 'application/json'])
            ->assertNoContent();
        $this->patchJson($profile, ['bio' => 'Here to listen.'])->assertNoContent();
        $this->getJson($profile)->assertJsonPath('data.accepts_challenges', false);

        $this->actingAs($challenger)->get($profile)->assertOk()
            ->assertSeeText('Not accepting challenges')->assertDontSee($challengeLink, false);
        $this->get('/guitarists')->assertOk()
            ->assertSeeText('Not accepting challenges')->assertDontSee($challengeLink, false);
        $this->postJson('/battles', [$field => $address])->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('battles', 0);
        $this->assertDatabaseCount('invitations', 0);
        Mail::assertNothingSent();

        $this->actingAs($owner)->patchJson($profile, ['accepts_challenges' => true])->assertNoContent();
        $this->actingAs($challenger)->postJson('/battles', [$field => $address])
            ->assertCreated()->assertJsonPath('data.status', 'pending');
        Mail::assertSent(BattleChallengeMail::class, fn ($mail) => $mail->hasTo($owner->email));
    }

    public function test_opting_out_does_not_cancel_pending_battles_or_block_outgoing_challenges(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['username' => 'admin']);
        $challenger = User::factory()->create(['username' => 'riffmaker']);
        $battleUrl = $this->actingAs($challenger)->postJson('/battles', ['opponent_username' => 'admin'])
            ->assertCreated()->json('data.battle_url');

        $this->actingAs($owner)->patchJson('/guitarists/admin', ['accepts_challenges' => false])->assertNoContent();
        $this->postJson(parse_url($battleUrl, PHP_URL_PATH).'/accept')->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->postJson('/battles', ['opponent_username' => 'riffmaker'])->assertCreated()->assertJsonPath('data.status', 'pending');
    }
}
