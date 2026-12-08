<section class="panel" aria-labelledby="change-password-title">
    <h2 id="change-password-title">Change password</h2>

    @if (session('status'))
        <p class="confirmation" role="status">{{ session('status') }}</p>
    @endif
    <form class="stack" method="post" action="{{ route('guitarists.password.change', $guitarist->username) }}">
        @csrf
        @method('PATCH')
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
            <label for="current-password">Current password</label>
            <input id="current-password" name="current_password" type="password" autocomplete="current-password" required @error('current_password') aria-invalid="true" @enderror>
        </div>
        <div class="field">
            <label for="new-password">New password</label>
            <input id="new-password" name="password" type="password" autocomplete="new-password" minlength="8" required @error('password') aria-invalid="true" @enderror>
        </div>
        <div class="field">
            <label for="confirm-password">Confirm new password</label>
            <input id="confirm-password" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
        </div>
        <button class="button button-primary" type="submit">Change password</button>
    </form>
</section>
<section class="panel" aria-labelledby="email-reset-title">
    <h2 id="email-reset-title">Reset by email</h2>
    <p class="muted">Use your account email to set a password if you forgot your current one or signed up with Google.</p>
    <form class="stack" method="post" action="{{ route('guitarists.password.email', $guitarist->username) }}">
        @csrf
        <button class="button button-secondary" type="submit">Email me a reset link</button>
    </form>
</section>
