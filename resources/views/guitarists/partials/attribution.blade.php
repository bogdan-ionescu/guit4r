@if ($profile['invited_by'] || $profile['invitations']->isNotEmpty())
    <section class="panel" aria-labelledby="invitation-history-title">
        <h2 id="invitation-history-title">Invitation history</h2>
        @if ($profile['invited_by'])
            <p>Invited by <a href="{{ $profile['invited_by']['url'] }}">{{ '@'.$profile['invited_by']['username'] }}</a></p>
        @endif
        @if ($profile['invitations']->isNotEmpty())
            <h3 class="invite-list-title">Invited guitarists</h3>
            <ul class="profile-list" aria-label="Guitarists invited">
                @foreach ($profile['invitations'] as $invitee)
                    <li><a href="{{ $invitee['url'] }}">{{ '@'.$invitee['username'] }}</a></li>
                @endforeach
            </ul>
        @endif
    </section>
@endif
