<section class="panel" aria-labelledby="edit-profile-title">
    <h2 id="edit-profile-title">Edit profile</h2>
    <form class="stack" method="post" action="{{ route('guitarists.update', $guitarist->username) }}" data-submit="reload">
        @csrf
        @method('PATCH')
        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
        <div class="field">
            <label for="profile-bio">Bio</label>
            <textarea id="profile-bio" name="bio" rows="5" maxlength="2000">{{ $profile['bio'] }}</textarea>
        </div>
        <div class="field">
            <label for="profile-location">Location</label>
            <input id="profile-location" name="location" value="{{ $profile['location'] }}" maxlength="120">
        </div>
        <div class="field">
            <label for="profile-external-url">External link</label>
            <input id="profile-external-url" name="external_url" type="url" inputmode="url"
                value="{{ $profile['external_url'] }}" maxlength="2048">
        </div>
        <button class="button button-primary" type="submit">Save profile</button>
    </form>
</section>
