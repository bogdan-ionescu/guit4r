<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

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

        if (! Auth::attempt($credentials)) {
            throw ValidationException::withMessages(['email' => 'The email or password is incorrect.']);
        }

        $request->session()->regenerate();

        return redirect($this->destination($request->input('next')));
    }

    public function showSignup(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('battles.index') : view('auth.form', ['mode' => 'signup']);
    }

    public function showOnboarding(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('battles.index');
        }

        return $request->session()->has('google_signup')
            ? view('auth.form', ['mode' => 'onboarding'])
            : redirect()->route('login');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('battles.index');
    }

    private function destination(mixed $next): string
    {
        return is_string($next) && preg_match('~\A/battles/[1-9][0-9]*\z~', $next)
            ? $next
            : route('battles.index', absolute: false);
    }
}
