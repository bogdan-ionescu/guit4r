<?php

namespace Tests\Feature;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_member_can_reset_their_password_from_a_single_use_emailed_link(): void
    {
        $this->withoutVite();
        Mail::fake();
        $member = User::factory()->create(['email' => 'player@example.test', 'username' => 'fretpilot']);

        $this->get('/sign-in')->assertOk()->assertSeeText('Forgot your password?');
        $this->post('/forgot-password', ['email' => 'PLAYER@example.test'])->assertRedirect('/forgot-password');
        Mail::assertSent(PasswordResetMail::class, fn ($mail) => $mail->hasTo($member->email));
        $mail = Mail::sent(PasswordResetMail::class)->first();
        $mail->assertSeeInHtml('Reset your password');
        $mail->assertSeeInText('Reset your password');

        $url = parse_url($mail->link);
        $this->get($url['path'].'?'.$url['query'])->assertOk()->assertSeeText('Reset your password');
        $credentials = [
            'email' => $member->email,
            'token' => basename($url['path']),
            'password' => 'A-new-guitar-password!',
            'password_confirmation' => 'A-new-guitar-password!',
        ];
        $this->post('/reset-password', $credentials)->assertRedirect('/sign-in');
        $this->assertTrue(Hash::check($credentials['password'], $member->fresh()->password));
        $this->post('/reset-password', $credentials)->assertSessionHasErrors('email');
        $this->post('/sign-in', ['email' => $member->email, 'password' => $credentials['password']])->assertRedirect('/battles');
        $this->assertAuthenticatedAs($member);
    }

    public function test_reset_requests_use_the_same_confirmation_for_unknown_accounts_and_do_not_create_them(): void
    {
        Mail::fake();
        $member = User::factory()->create(['email' => 'player@example.test', 'username' => 'fretpilot']);

        $known = $this->post('/forgot-password', ['email' => $member->email])->assertRedirect('/forgot-password');
        $message = $known->getSession()->get('status');
        $this->assertIsString($message);
        $this->post('/forgot-password', ['email' => 'missing@example.test'])
            ->assertRedirect('/forgot-password')->assertSessionHas('status', $message);

        Mail::assertSentCount(1);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_reset_links_expire_and_cannot_be_used_for_another_account(): void
    {
        $member = User::factory()->create(['username' => 'fretpilot']);
        $other = User::factory()->create(['username' => 'stringpilot']);
        $credentials = [
            'token' => Password::createToken($member),
            'password' => 'A-new-guitar-password!',
            'password_confirmation' => 'A-new-guitar-password!',
        ];

        $this->post('/reset-password', $credentials + ['email' => $other->email])->assertSessionHasErrors('email');
        $this->travel(61)->minutes();
        $this->post('/reset-password', $credentials + ['email' => $member->email])->assertSessionHasErrors('email');

        $this->assertSame($member->password, $member->fresh()->password);
        $this->assertSame($other->password, $other->fresh()->password);
    }
}
