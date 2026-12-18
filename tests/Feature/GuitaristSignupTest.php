<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\InteractsWithAudio;
use Tests\TestCase;

class GuitaristSignupTest extends TestCase
{
    use InteractsWithAudio, RefreshDatabase;

    public function test_email_signup_reserves_a_username_and_immediately_publishes_a_profile(): void
    {
        $this->postJson('/register', $this->registration('fretpilot', 'pilot@example.test'))
            ->assertCreated();

        $this->assertAuthenticated();
        Auth::logout();

        $this->getJson('/fretpilot')
            ->assertOk()
            ->assertJsonPath('data.username', 'fretpilot')
            ->assertJsonMissingPath('data.email');
    }

    public function test_email_signup_requires_a_username(): void
    {
        $registration = $this->registration('fretpilot', 'pilot@example.test');
        unset($registration['username']);

        $this->postJson('/register', $registration)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');

        $this->assertGuest();
    }

    public function test_a_reserved_username_is_unavailable_to_another_email_account(): void
    {
        $this->postJson('/register', $this->registration('fretpilot', 'pilot@example.test'))
            ->assertCreated();
        Auth::logout();

        $this->postJson('/register', $this->registration('fretpilot', 'another@example.test'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');

        $this->assertGuest();
    }

    #[TestWith(['members'])]
    #[TestWith(['battles'])]
    #[TestWith(['notifications'])]
    #[TestWith(['media'])]
    #[TestWith(['sign-up'])]
    #[TestWith(['admin'])]
    #[TestWith(['producers'])]
    #[TestWith(['judges'])]
    #[TestWith(['fans'])]
    public function test_application_paths_are_reserved_as_usernames(string $username): void
    {
        $this->postJson('/register', $this->registration($username, 'pilot@example.test'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');

        $this->assertGuest();
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_google_signup_publishes_a_profile_as_soon_as_the_guitarist_claims_a_username(bool $invited): void
    {
        $authorizationUrl = 'https://accounts.google.com/o/oauth2/v2/auth?state=test-state';
        $googleUser = (new GoogleUser)->map([
            'id' => 'google-fretpilot',
            'name' => 'Fret Pilot',
            'email' => 'pilot@example.test',
        ]);

        $provider = $this->mock(Provider::class);
        $provider->shouldReceive('redirect')->andReturn(redirect()->away($authorizationUrl));
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $redirect = '/auth/google/redirect';
        if ($invited) {
            $redirect .= '?invite='.$this->invitationFor('pilot@example.test');
        }
        $this->get($redirect)->assertRedirect($authorizationUrl);
        $this->get('/auth/google/callback?code=test-code&state=test-state')
            ->assertRedirect('/onboarding/username');

        $this->getJson('/fretpilot')->assertNotFound();

        $this->postJson('/onboarding/username', ['username' => 'fretpilot'])
            ->assertCreated()->assertJsonPath('data.membership_pending', ! $invited);

        $this->assertAuthenticated();
        $guitaristId = Auth::id();
        Auth::logout();

        $this->getJson('/fretpilot')
            ->assertOk()
            ->assertJsonPath('data.username', 'fretpilot')
            ->assertJsonMissingPath('data.email');

        $this->get('/auth/google/callback?code=return-code&state=test-state')
            ->assertRedirect('/fretpilot');

        $this->assertSame($guitaristId, Auth::id());
        $provider->shouldHaveReceived('redirect')->once();
        $provider->shouldHaveReceived('user')->twice();
    }

    public function test_verified_gmail_links_to_an_existing_password_account(): void
    {
        $this->postJson('/register', $this->registration('fretpilot', 'pilot@gmail.com'))->assertCreated();
        $member = User::findOrFail(Auth::id());
        $userCount = User::count();
        Auth::logout();

        $this->mockGoogleCallback('google-pilot', 'PILOT@gmail.com', true, 'another-address@gmail.com');
        $this->get('/auth/google/callback')->assertRedirect('/fretpilot');
        $this->assertAuthenticatedAs($member);
        $this->assertSame('google-pilot', $member->fresh()->google_id);
        $this->assertSame($member->password, $member->fresh()->password);
        $this->assertDatabaseCount('users', $userCount);

        Auth::logout();
        $this->post('/sign-in', ['email' => 'pilot@gmail.com', 'password' => 'Fretboard-123!'])->assertRedirect('/battles');
        $this->assertAuthenticatedAs($member);

        Auth::logout();
        $this->get('/auth/google/callback')->assertRedirect('/fretpilot');
        $this->assertAuthenticatedAs($member);
    }

    #[TestWith(['pilot@gmail.com', 'pilot@gmail.com', false])]
    #[TestWith(['pilot@example.test', 'pilot@example.test', true])]
    #[TestWith(['fret.pilot@gmail.com', 'fretpilot@gmail.com', true])]
    public function test_google_does_not_link_an_unverified_non_gmail_or_nonmatching_address(string $stored, string $returned, bool $verified): void
    {
        $member = User::factory()->create(['username' => 'fretpilot', 'email' => $stored]);
        $this->mockGoogleCallback('google-pilot', $returned, $verified);

        $this->get('/auth/google/callback')->assertRedirect('/onboarding/username');
        $this->assertGuest();
        $this->assertNull($member->fresh()->google_id);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_verified_gmail_cannot_replace_an_existing_google_link_or_reopen_a_deleted_account(bool $deleted): void
    {
        $member = User::factory()->create([
            'username' => 'fretpilot',
            'email' => 'pilot@gmail.com',
            'google_id' => $deleted ? null : 'google-original',
        ]);
        if ($deleted) {
            $member->delete();
        }
        $this->mockGoogleCallback('google-other', $member->email, true);

        $this->get('/auth/google/callback')->assertForbidden();
        $this->assertGuest();
        $this->assertSame($member->google_id, $member->fresh()->google_id);
    }

    private function mockGoogleCallback(string $id, string $email, bool $verified, ?string $returnEmail = null): void
    {
        $identity = fn (string $address) => (new GoogleUser)
            ->setRaw(['email_verified' => $verified])
            ->map(['id' => $id, 'name' => 'Fret Pilot', 'email' => $address]);
        $provider = $this->mock(Provider::class);
        $provider->shouldReceive('user')->andReturn($identity($email), $identity($returnEmail ?? $email));
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    public function test_google_signup_shares_the_email_signup_username_registry(): void
    {
        $this->postJson('/register', $this->registration('fretpilot', 'pilot@example.test'))
            ->assertCreated();
        Auth::logout();

        $googleUser = (new GoogleUser)->map([
            'id' => 'google-another',
            'name' => 'Another Guitarist',
            'email' => 'another@example.test',
        ]);
        $provider = $this->mock(Provider::class);
        $provider->shouldReceive('redirect')->andReturn(redirect()->away('https://accounts.google.com/'));
        $provider->shouldReceive('user')->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/callback?code=test-code&state=test-state')
            ->assertRedirect('/onboarding/username');
        $this->postJson('/onboarding/username', ['username' => 'fretpilot'])
            ->assertUnprocessable()->assertJsonValidationErrors('username');

        $wrong = $this->invitationFor('wrong@example.test');
        $this->get('/auth/google/redirect?invite='.$wrong)->assertRedirect();
        $this->get('/auth/google/callback?code=test-code&state=test-state')->assertRedirect('/onboarding/username');
        $this->postJson('/onboarding/username', ['username' => 'new-handle'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');

        $correct = $this->invitationFor('another@example.test');
        $this->get('/auth/google/redirect?invite='.$correct)->assertRedirect();
        $this->get('/auth/google/callback?code=test-code&state=test-state')->assertRedirect('/onboarding/username');
        $this->postJson('/onboarding/username', ['username' => 'fretpilot'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');

        $this->postJson('/onboarding/username', ['username' => 'another'])
            ->assertCreated();

        $provider->shouldHaveReceived('user')->times(3);
    }

    public function test_a_profile_owner_can_publish_manage_and_share_a_standalone_recording(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $other = User::factory()->create(['username' => 'another']);
        $profile = "/{$owner->username}";

        $recording = $this->publishRecording($owner, 'Original solo', 21)
            ->assertJsonPath('data.title', 'Original solo');
        $recordingId = $recording->json('data.id');
        $recordingPath = "{$profile}/recordings/{$recordingId}";

        Auth::logout();
        $mediaUrl = $this->getJson($profile)
            ->assertOk()
            ->assertJsonCount(1, 'data.recordings')
            ->assertJsonPath('data.recordings.0.id', $recordingId)
            ->assertJsonPath('data.recordings.0.title', 'Original solo')
            ->json('data.recordings.0.audio_url');
        $this->assertPlayableAudio($mediaUrl, 21);

        $this->patchJson($recordingPath, ['title' => 'Guest edit'])->assertUnauthorized();
        $this->deleteJson($recordingPath)->assertUnauthorized();

        $this->actingAs($other)->post("{$profile}/recordings", [
            'title' => 'Someone else’s upload',
            'audio' => $this->wavUpload(22),
        ], ['Accept' => 'application/json'])->assertForbidden();
        $this->patchJson($recordingPath, ['title' => 'Someone else’s edit'])->assertForbidden();
        $this->deleteJson($recordingPath)->assertForbidden();

        Auth::logout();
        $this->getJson($profile)
            ->assertOk()
            ->assertJsonCount(1, 'data.recordings')
            ->assertJsonPath('data.recordings.0.title', 'Original solo');
        $this->assertPlayableAudio($mediaUrl, 21);

        $this->actingAs($owner)->patchJson($recordingPath, ['title' => 'Renamed solo'])
            ->assertOk();
        Auth::logout();
        $this->getJson($profile)
            ->assertOk()
            ->assertJsonPath('data.recordings.0.title', 'Renamed solo');

        $this->actingAs($owner)->deleteJson($recordingPath)->assertNoContent();
        Auth::logout();
        $this->getJson($profile)->assertOk()->assertJsonCount(0, 'data.recordings');
        $this->get($mediaUrl)->assertNotFound();
    }

    public function test_a_standalone_catalog_can_grow_without_replacing_earlier_recordings(): void
    {
        Storage::fake(config('filesystems.default'));
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $recordings = [];

        for ($take = 1; $take <= 26; $take++) {
            $recordings[$take] = $this->publishRecording($owner, "Solo {$take}", $take)
                ->assertJsonStructure(['data' => ['id', 'audio_url']])
                ->json('data');
        }

        Auth::logout();

        $this->assertCount(26, array_unique(array_column($recordings, 'id')));
        $this->assertPlayableAudio($recordings[1]['audio_url'], 1);
        $this->assertPlayableAudio($recordings[26]['audio_url'], 26);
    }

    private function publishRecording(User $owner, string $title, int $sample): TestResponse
    {
        return $this->actingAs($owner)
            ->post("/{$owner->username}/recordings", [
                'title' => $title,
                'audio' => $this->wavUpload($sample),
            ], ['Accept' => 'application/json'])
            ->assertCreated();
    }

    private function invitationFor(string $email): string
    {
        Mail::fake();
        $sender = User::factory()->create(['username' => fake()->unique()->userName()]);
        $response = $this->actingAs($sender)->postJson('/invitations', ['email' => $email])->assertCreated();
        Auth::logout();
        parse_str(parse_url($response->json('data.invitation_url'), PHP_URL_QUERY), $query);

        return $query['invite'];
    }

    private function registration(string $username, string $email): array
    {
        return [
            'username' => $username,
            'email' => $email,
            'invite' => $this->invitationFor($email),
            'password' => 'Fretboard-123!',
            'password_confirmation' => 'Fretboard-123!',
        ];
    }
}
