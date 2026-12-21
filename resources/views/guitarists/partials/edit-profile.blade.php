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
        <div class="field">
            <label for="profile-accepts-challenges">Battle challenges</label>
            <select id="profile-accepts-challenges" name="accepts_challenges" aria-describedby="profile-challenges-help">
                <option value="1" @selected($profile['accepts_challenges'])>Accept new challenges</option>
                <option value="0" @selected(! $profile['accepts_challenges'])>Do not accept new challenges</option>
            </select>
            <p class="hint" id="profile-challenges-help">Turning this off blocks new incoming challenges. You can still start a challenge or respond to one you already received.</p>
        </div>
        <button class="button button-primary" type="submit">Save profile</button>
    </form>
</section>
<section class="panel account-deletion-panel" aria-labelledby="delete-account-title">
    <h2 id="delete-account-title">Delete account</h2>
    <p class="hint">Your recordings will be removed from your profile and future backing track choices. Audio, attribution, and battle links needed by existing licensed battles will be preserved.</p>
    <form method="post" action="{{ route('guitarists.show', $guitarist->username, absolute: false) }}" data-submit="reload"
        data-confirm="Delete your account? Recordings used in existing licensed battles will keep their audio, attribution and battle links.">
        @csrf
        @method('DELETE')
        <button class="button button-quiet" type="submit">Delete account</button>
    </form>
</section>
