@if ($profile['invited_by'] || $profile['invitations']->isNotEmpty())
    @php($compact = $compact ?? false)
    <section @class(['profile-attribution', 'panel' => ! $compact]) aria-labelledby="invitation-history-title">
        <h2 id="invitation-history-title" @class(['sr-only' => $compact])>Invitation history</h2>
        @if ($profile['invited_by'])
            <p>Invited by <a href="{{ $profile['invited_by']['url'] }}">{{ '@'.$profile['invited_by']['username'] }}</a></p>
        @endif
        @if ($profile['invitations']->isNotEmpty())
            @if ($compact)
                <details>
                    <summary>Invited guitarists ({{ $profile['invitations']->count() }})</summary>
            @else
                <div>
                    <h3 class="invite-list-title">Invited guitarists</h3>
            @endif
                <ul class="profile-list" aria-label="Guitarists invited">
                    @foreach ($profile['invitations'] as $invitee)
                        <li><a href="{{ $invitee['url'] }}">{{ '@'.$invitee['username'] }}</a></li>
                    @endforeach
                </ul>
            @if ($compact)
                </details>
            @else
                </div>
            @endif
        @endif
    </section>
@endif
