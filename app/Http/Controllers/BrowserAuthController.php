<?php

namespace App\Http\Controllers;

use App\Models\Invitation;
use App\Support\PostHogLogs;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use PostHog\Laravel\Facades\PostHog;

class BrowserAuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        $next = $this->destination($request->query('next'));

        return Auth::check() ? redirect($next) : view('auth.form', ['mode' => 'login', 'next' => $next]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt([
            'password' => $credentials['password'],
            fn (Builder $query) => $query->withEmail($credentials['email']),
        ])) {
            PostHogLogs::warn('Password login failed', ['login_method' => 'password']);

            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        $request->session()->regenerate();

        // Identity changes mid-request here, so identify explicitly with the stable primary key.
        $user = Auth::user();
        if ($user !== null) {
            PostHog::identify([
                'distinctId' => $user->getPostHogDistinctId(),
                'properties' => $user->getPostHogProperties(),
            ]);
            PostHog::capture('user_logged_in', ['login_method' => 'password'], $user->getPostHogDistinctId());
        }

        return redirect($this->destination($request->input('next')));
    }

    public function showSignup(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('battles.index');
        }

        $token = $request->query('invite');
        $invitation = Invitation::unredeemed($token);

        if ($token !== null && ! $invitation) {
            return view('auth.form', ['mode' => 'invalid-invite']);
        }

        return view('auth.form', ['mode' => 'signup', 'invite' => $token, 'email' => $invitation?->email]);
    }

    public function showOnboarding(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('battles.index');
        }

        return $request->session()->has('google_signup')
            ? view('auth.form', ['mode' => 'onboarding', 'invite' => $request->session()->get('google_signup.invite')])
            : redirect()->route('login');
    }

    public function logout(Request $request): RedirectResponse
    {
        // Capture before logout, while the request still has a signed-in user.
        if (Auth::check()) {
            PostHog::capture('user_logged_out');
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('battles.index');
    }

    private function destination(mixed $next): string
    {
        return is_string($next) && preg_match('~\A/battles/(?:[a-f0-9]{32}|[1-9][0-9]*)\z~', $next)
            ? $next
            : route('battles.index', absolute: false);
    }
}
