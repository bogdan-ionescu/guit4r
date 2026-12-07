<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse;

class SignupController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $this->requireGuest();
        $this->normalizeUsername($request);

        $data = $request->validate([
            'username' => $this->usernameRules(),
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        return $this->createAccount($request, $data + ['name' => $data['username']]);
    }

    public function redirectToGoogle(): RedirectResponse
    {
        $this->requireGuest();

        return Socialite::driver('google')->redirect();
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        $this->requireGuest();
        $request->session()->forget('google_signup');

        try {
            $identity = Socialite::driver('google')->user();
        } catch (InvalidStateException) {
            abort(403, 'The Google sign-in session has expired.');
        }

        $googleId = $identity->getId();
        abort_if(blank($googleId), 422, 'Google did not return an account ID.');

        $user = User::withTrashed()->where('google_id', $googleId)->first();
        if ($user) {
            abort_if($user->trashed(), 403);
            $this->signIn($request, $user);

            return redirect()->route('guitarists.show', $user->username);
        }

        $email = $identity->getEmail();
        abort_unless(is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL), 422, 'Google did not return a valid email address.');

        $request->session()->put('google_signup', [
            'google_id' => $googleId,
            'email' => $email,
            'name' => $identity->getName(),
        ]);

        return redirect('/onboarding/username');
    }

    public function claimUsername(Request $request): JsonResponse
    {
        $this->requireGuest();
        $identity = $request->session()->get('google_signup');
        abort_unless($identity, 401);
        $this->normalizeUsername($request);
        $data = $request->validate(['username' => $this->usernameRules()]);

        return $this->createAccount($request, [
            'username' => $data['username'],
            'name' => Str::limit($identity['name'] ?: $data['username'], 255, ''),
            'email' => $identity['email'],
            'google_id' => $identity['google_id'],
            'password' => Str::random(64),
        ]);
    }

    private function createAccount(Request $request, array $data): JsonResponse
    {
        $rules = [
            'username' => ['unique:users,username'],
            'email' => ['unique:users,email'],
            'google_id' => ['sometimes', 'unique:users,google_id'],
        ];

        Validator::make($data, $rules)->validate();

        try {
            $user = User::create($data);
        } catch (UniqueConstraintViolationException) {
            Validator::make($data, $rules)->validate();
            abort(409, 'An account already uses these credentials.');
        }

        $this->signIn($request, $user);

        return response()->json(['data' => ['username' => $user->username]], 201);
    }

    private function signIn(Request $request, User $user): void
    {
        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('google_signup');
    }

    private function requireGuest(): void
    {
        abort_if(Auth::check(), 403);
    }

    private function usernameRules(): array
    {
        return ['required', 'string', 'max:32', 'regex:/\A[a-z0-9][a-z0-9_-]*\z/'];
    }

    private function normalizeUsername(Request $request): void
    {
        if (is_string($request->input('username'))) {
            $request->merge(['username' => Str::lower($request->input('username'))]);
        }
    }
}
