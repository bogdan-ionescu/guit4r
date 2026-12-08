@extends('layouts.guit4r')

@php($title = $token === null ? 'Forgot your password?' : 'Reset your password')

@section('title', $title)

@section('content')
    <section class="panel auth-panel" aria-labelledby="auth-title">
        <h1 id="auth-title">{{ $title }}</h1>
        @if (session('status'))
            <p class="confirmation" role="status">{{ session('status') }}</p>
        @endif
        <form class="stack" method="post" action="{{ route($token === null ? 'password.email' : 'password.update') }}">
            @csrf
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
                <input id="email" name="email" type="email" value="{{ old('email', $email) }}" autocomplete="username" required @error('email') aria-invalid="true" @enderror>
            </div>
            @if ($token !== null)
                <input type="hidden" name="token" value="{{ $token }}">
                <div class="field">
                    <label for="password">New password</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required @error('password') aria-invalid="true" @enderror>
                </div>
                <div class="field">
                    <label for="password-confirmation">Confirm new password</label>
                    <input id="password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
                </div>
            @endif
            <button type="submit" class="button button-primary">{{ $token === null ? 'Send reset link' : 'Reset password' }}</button>
        </form>
        <p class="form-link"><a href="{{ route('login') }}">Back to sign in</a></p>
    </section>
@endsection
