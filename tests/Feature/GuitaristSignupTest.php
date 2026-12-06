<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Tests\TestCase;

class GuitaristSignupTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_signup_reserves_a_username_and_immediately_publishes_a_profile(): void
    {
        $this->postJson('/register', $this->registration('fretpilot', 'pilot@example.test'))
            ->assertCreated();

        $this->assertAuthenticated();
        Auth::logout();

        $this->getJson('/guitarists/fretpilot')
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

    public function test_google_signup_publishes_a_profile_as_soon_as_the_guitarist_claims_a_username(): void
    {
        $authorizationUrl = 'https://accounts.google.com/o/oauth2/v2/auth?state=test-state';
        $googleUser = (new GoogleUser)->map([
            'id' => 'google-fretpilot',
            'name' => 'Fret Pilot',
            'email' => 'pilot@example.test',
        ]);

        $provider = $this->mock(Provider::class);
        $provider->shouldReceive('redirect')->once()->andReturn(redirect()->away($authorizationUrl));
        $provider->shouldReceive('user')->twice()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/redirect')->assertRedirect($authorizationUrl);
        $this->get('/auth/google/callback?code=test-code&state=test-state')
            ->assertRedirect('/onboarding/username');

        $this->getJson('/guitarists/fretpilot')->assertNotFound();

        $this->postJson('/onboarding/username', ['username' => 'fretpilot'])
            ->assertCreated();

        $this->assertAuthenticated();
        $guitaristId = Auth::id();
        Auth::logout();

        $this->getJson('/guitarists/fretpilot')
            ->assertOk()
            ->assertJsonPath('data.username', 'fretpilot')
            ->assertJsonMissingPath('data.email');

        $this->get('/auth/google/callback?code=return-code&state=test-state')
            ->assertRedirect('/guitarists/fretpilot');

        $this->assertSame($guitaristId, Auth::id());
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
        $provider->shouldReceive('user')->once()->andReturn($googleUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

        $this->get('/auth/google/callback?code=test-code&state=test-state')
            ->assertRedirect('/onboarding/username');

        $this->postJson('/onboarding/username', ['username' => 'fretpilot'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('username');

        $this->postJson('/onboarding/username', ['username' => 'another'])
            ->assertCreated();
    }

    private function registration(string $username, string $email): array
    {
        return [
            'username' => $username,
            'email' => $email,
            'password' => 'Fretboard-123!',
            'password_confirmation' => 'Fretboard-123!',
        ];
    }
}
