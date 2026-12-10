@extends('layouts.guit4r')

@php
    $title = match ($mode) {
        'login' => 'Sign in',
        'signup' => 'Create your account',
        'invalid-invite' => 'Invitation unavailable',
        default => 'Choose your username',
    };
@endphp

@section('title', $title)

@section('content')
    <section class="panel auth-panel" aria-labelledby="auth-title">
        <h1 id="auth-title">{{ $title }}</h1>

        @if ($mode === 'login')
            @if (session('status'))
                <p class="confirmation" role="status">{{ session('status') }}</p>
            @endif
            <form method="post" action="{{ route('login.store') }}" class="stack">
                @csrf
                <input type="hidden" name="next" value="{{ $next }}">
                @if ($errors->any())
                    <div class="form-errors" role="alert">
                        <ul>
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="field">
                    <label for="email">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required @error('email') aria-invalid="true" @enderror>
                </div>
                <div class="field">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required @error('password') aria-invalid="true" @enderror>
                </div>
                <button class="button button-primary" type="submit">Sign in</button>
            </form>
            <p class="form-link"><a href="{{ route('password.request') }}">Forgot your password?</a></p>
            <p class="form-link">New to GUIT4R? <a href="{{ route('signup') }}">Sign up</a></p>
        @elseif ($mode === 'invalid-invite')
            <p class="muted">This invitation is invalid or has already been used.</p>
            <p class="form-link"><a href="{{ route('signup') }}">Sign up without an invitation</a></p>
            <p class="form-link">Already a member? <a href="{{ route('login') }}">Sign in</a></p>
        @else
            @unless ($invite)
                <p class="muted">Set up your profile and upload recordings while you wait for a member invitation. Once invited, you can challenge other guitarists and vote on battles.</p>
            @endunless
            <form method="post" action="{{ $mode === 'signup' ? '/register' : '/onboarding/username' }}" class="stack" data-submit="profile">
                @csrf
                <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                <div class="field">
                    <label for="username">Username</label>
                    <input id="username" name="username" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="32" aria-describedby="username-help" required>
                    <p class="muted hint" id="username-help">Use letters, numbers, underscores, or hyphens. Your username is public.</p>
                </div>
                @if ($mode === 'signup')
                    @if ($invite)
                        <input type="hidden" name="invite" value="{{ $invite }}">
                    @endif
                    <div class="field">
                        <label for="email">Email address</label>
                        <input id="email" name="email" type="email" value="{{ $email }}" autocomplete="email" @readonly($invite) required>
                    </div>
                    <div class="field">
                        <label for="password">Password</label>
                        <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
                    </div>
                    <div class="field">
                        <label for="password-confirmation">Confirm password</label>
                        <input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
                    </div>
                @endif
                <button class="button button-primary" type="submit">{{ $mode === 'signup' ? 'Create account' : 'Save username' }}</button>
            </form>
            @if ($mode === 'signup')
                <p class="form-link">Already have an account? <a href="{{ route('login') }}">Sign in</a></p>
            @endif
        @endif

        @if (in_array($mode, ['login', 'signup'], true))
            <a class="button button-secondary google-link" href="{{ $mode === 'signup' && $invite ? url()->query('/auth/google/redirect', ['invite' => $invite]) : url('/auth/google/redirect') }}">Continue with Google</a>
        @endif
    </section>
@endsection
