<section class="panel" aria-labelledby="invite-title">
    <h2 id="invite-title">Invite a guitarist</h2>
    <form class="stack" action="{{ route('invitations.store') }}" method="post" data-submit="invitation">
        @csrf
        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
        <div class="field">
            <label for="invite-email">Recipient email</label>
            <input id="invite-email" name="email" type="email" autocomplete="off" maxlength="255" required>
        </div>
        <button class="button button-primary" type="submit">Send invitation</button>
        <x-share-link />
    </form>

    @if ($pendingInvitations->isNotEmpty())
        <h3 class="invite-list-title">Open invitations</h3>
        <ul class="profile-list">
            @foreach ($pendingInvitations as $invitation)
                <li class="stack">
                    <p>{{ $invitation->email }} · {{ $invitation->challenge ? 'Battle challenge' : 'Invitation' }}</p>
                    <x-share-link :url="$invitation->signupUrl()" />
                </li>
            @endforeach
        </ul>
    @endif
</section>
