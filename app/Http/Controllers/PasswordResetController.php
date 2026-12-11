<?php

namespace App\Http\Controllers;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use PostHog\Laravel\Facades\PostHog;
use Illuminate\View\View;
use Throwable;

class PasswordResetController extends Controller
{
    public function showRequest(): View
    {
        return view('auth.reset-password', ['email' => null, 'token' => null]);
    }

    public function send(Request $request): RedirectResponse
    {
        $email = $request->validate(['email' => ['required', 'email', 'max:255']])['email'];
        $this->sendLink($email);

        return redirect()->route('password.request')
            ->with('status', 'If an account exists for that email, a password reset link will be sent.');
    }

    public function sendFromProfile(User $guitarist): RedirectResponse
    {
        $sent = $this->sendLink($guitarist->email);

        return $this->passwordTab($guitarist)->with('status', $sent
            ? 'A password reset link was sent to your account email.'
            : 'A new reset link could not be sent. Check your email or try again shortly.');
    }

    private function sendLink(string $email): bool
    {
        return Password::sendResetLink([fn ($query) => $query->withEmail($email)], function (User $user, string $token) {
            $link = rtrim(config('app.url'), '/').route('password.reset', [
                'token' => $token,
                'email' => $user->email,
            ], absolute: false);

            try {
                Mail::to($user->email)->send(new PasswordResetMail($link));
            } catch (Throwable $exception) {
                Password::deleteToken($user);
                report($exception);

                return false;
            }
        }) === Password::RESET_LINK_SENT;
    }

    public function showReset(Request $request, string $token): Response
    {
        $email = $request->query('email');

        return response()->view('auth.reset-password', [
            'email' => is_string($email) ? $email : null,
            'token' => $token,
        ], headers: ['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store']);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'token' => ['required', 'string', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $member = User::withEmail($data['email'])->first();
        abort_if($request->user() && $member && ! $request->user()->is($member), 403);
        $status = $member === null ? Password::INVALID_USER : DB::transaction(function () use ($member, $data) {
            $member = User::lockForMutation($member->id);
            $data['email'] = $member->email;

            return Password::reset($data, function (User $user, string $password) {
                $user->password = $password;
                $user->setRememberToken(Str::random(60));
                $user->saveOrFail();
                DB::afterCommit(fn () => event(new PasswordReset($user)));
            });
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This reset link is invalid or has expired. Request a new one.']);
        }

        PostHog::capture('password_reset_completed', [
            'was_signed_in' => $request->user() !== null,
        ], $member->getPostHogDistinctId());

        if ($request->user()) {
            $request->session()->regenerate();

            return $this->passwordTab($request->user())->with('status', 'Password updated.');
        }

        return redirect()->route('login')->with('status', 'Password updated. Sign in with your new password.');
    }

    public function change(Request $request, User $guitarist): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        DB::transaction(function () use ($guitarist, $data) {
            $owner = User::lockForMutation($guitarist->id);
            if (! Hash::check($data['current_password'], $owner->password)) {
                throw ValidationException::withMessages(['current_password' => 'The current password is incorrect.']);
            }

            $owner->password = $data['password'];
            $owner->setRememberToken(Str::random(60));
            $owner->saveOrFail();
            Password::deleteToken($owner);
        });

        $request->session()->regenerate();

        return $this->passwordTab($guitarist)->with('status', 'Password updated.');
    }

    private function passwordTab(User $guitarist): RedirectResponse
    {
        return redirect()->route('guitarists.manage', ['guitarist' => $guitarist->username, 'section' => 'password']);
    }
}
