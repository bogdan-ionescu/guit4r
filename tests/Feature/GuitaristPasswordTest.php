<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class GuitaristPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guitarist_can_change_their_password_from_manage_profile(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $manage = '/guitarists/fretpilot/manage';
        $tab = $manage.'?section=password';

        $this->actingAs($owner)->get($manage)->assertOk()->assertSee('href="'.url($tab).'"', false);
        $this->get($tab)->assertOk()->assertSeeText('Change password')->assertSeeText('Current password');
        $token = Password::createToken($owner);

        $this->from($tab)->patch('/guitarists/fretpilot/password', $this->credentials())
            ->assertRedirect($tab)->assertSessionHas('status');
        $this->assertAuthenticatedAs($owner);
        $this->assertFalse(Password::tokenExists($owner, $token));
        $this->assertFalse(Hash::check('password', $owner->fresh()->password));

        Auth::logout();
        $this->post('/sign-in', ['email' => $owner->email, 'password' => $this->credentials()['password']])
            ->assertRedirect('/battles');
        $this->assertAuthenticatedAs($owner);
    }

    public function test_only_the_owner_with_the_current_password_and_a_matching_confirmation_can_change_it(): void
    {
        $owner = User::factory()->create(['username' => 'fretpilot']);
        $other = User::factory()->create(['username' => 'stringpilot']);
        $url = '/guitarists/fretpilot/password';

        $this->patchJson($url, $this->credentials())->assertUnauthorized();
        $this->actingAs($other)->get('/guitarists/fretpilot/manage?section=password')->assertForbidden();
        $this->patchJson($url, $this->credentials())->assertForbidden();
        $this->actingAs($owner)->patchJson($url, array_replace($this->credentials(), ['current_password' => 'wrong']))
            ->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->patchJson($url, array_replace($this->credentials(), ['password_confirmation' => 'different']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertSame($owner->password, $owner->fresh()->password);
    }

    public function test_the_password_tab_can_email_a_reset_link_to_the_owner_without_their_current_password(): void
    {
        Mail::fake();
        $owner = User::factory()->create(['username' => 'fretpilot', 'google_id' => 'google-fretpilot']);
        $other = User::factory()->create(['username' => 'stringpilot']);
        $tab = '/guitarists/fretpilot/manage?section=password';
        $request = '/guitarists/fretpilot/password/reset-link';

        $this->actingAs($other)->post($request)->assertForbidden();
        $this->actingAs($owner)->post($request, ['email' => $other->email])->assertRedirect($tab);
        Mail::assertSent(PasswordResetMail::class, fn ($mail) => $mail->hasTo($owner->email));
        Mail::assertSentCount(1);
        $url = parse_url(Mail::sent(PasswordResetMail::class)->first()->link);

        $this->withoutVite()->get($url['path'].'?'.$url['query'])->assertOk();
        $credentials = $this->credentials() + ['token' => basename($url['path'])];
        unset($credentials['current_password']);
        $this->post('/reset-password', $credentials + ['email' => $owner->email])
            ->assertRedirect($tab)->assertSessionHas('status');
        $this->assertAuthenticatedAs($owner);
        $this->assertTrue(Hash::check($credentials['password'], $owner->fresh()->password));
    }

    private function credentials(): array
    {
        return [
            'current_password' => 'password',
            'password' => 'A-new-guitar-password!',
            'password_confirmation' => 'A-new-guitar-password!',
        ];
    }
}
