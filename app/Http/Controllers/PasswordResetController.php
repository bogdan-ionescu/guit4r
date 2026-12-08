<?php

namespace App\Http\Controllers;

use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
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

        Password::sendResetLink([fn ($query) => $query->withEmail($email)], function (User $user, string $token) {
            $link = rtrim(config('app.url'), '/').route('password.reset', [
                'token' => $token,
                'email' => $user->email,
            ], absolute: false);

            try {
                Mail::to($user->email)->send(new PasswordResetMail($link));
            } catch (Throwable $exception) {
                Password::deleteToken($user);
                report($exception);
            }
        });

        return redirect()->route('password.request')
            ->with('status', 'If an account exists for that email, a password reset link will be sent.');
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

        return redirect()->route('login')->with('status', 'Password updated. Sign in with your new password.');
    }
}
