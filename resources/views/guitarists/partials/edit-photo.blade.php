<section class="panel profile-photo-panel" aria-labelledby="profile-photo-title">
    <h2 id="profile-photo-title">Profile photo</h2>
    <form class="stack" method="post" action="{{ route('guitarists.avatar.store', $guitarist->username) }}"
        enctype="multipart/form-data" data-submit="reload">
        @csrf
        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
        <div class="field">
            <label for="profile-photo">Profile photo</label>
            <input type="file" id="profile-photo" name="avatar" accept="image/jpeg,image/png,image/webp"
                aria-describedby="profile-photo-help" required>
            <p class="muted hint" id="profile-photo-help">JPEG, PNG, or WebP up to 5 MB.</p>
        </div>
        <button class="button button-primary" type="submit">Save photo</button>
    </form>
    @if ($profile['avatar_url'])
        <form method="post" action="{{ route('guitarists.avatar.destroy', $guitarist->username) }}" data-submit="reload">
            @csrf
            @method('DELETE')
            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
            <button class="button button-secondary" type="submit">Remove photo</button>
        </form>
    @endif
</section>
