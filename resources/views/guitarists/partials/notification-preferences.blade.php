<section class="panel" aria-labelledby="notification-preferences-title">
    <h2 id="notification-preferences-title">Notification preferences</h2>
    <p class="hint">Choose what appears in your Notifications feed and what reaches your email.</p>
    <form method="post" action="{{ route('guitarists.notification-preferences.update', $guitarist, absolute: false) }}" data-submit="reload">
        @csrf
        @method('PATCH')
        <div class="members-table-scroll notification-preferences-scroll">
            <table class="notification-preferences-table">
                <colgroup>
                    <col class="notification-preferences-activity-column">
                    <col class="notification-preferences-channel-column">
                    <col class="notification-preferences-channel-column">
                </colgroup>
                <thead>
                    <tr>
                        <th scope="col">Activity</th>
                        <th scope="col">In-app</th>
                        <th scope="col">Email</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($notificationPreferences as $key => $preference)
                        <tr>
                            <th scope="row">{{ $preference['label'] }}</th>
                            @foreach (['in_app' => 'In-app', 'email' => 'Email'] as $channel => $label)
                                <td>
                                    <input type="hidden" name="preferences[{{ $key }}][{{ $channel }}]" value="0">
                                    <input type="checkbox" name="preferences[{{ $key }}][{{ $channel }}]" value="1"
                                        aria-label="{{ $label }} notifications for {{ $preference['label'] }}"
                                        @checked($preference[$channel])>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <button class="button button-primary" type="submit">Save preferences</button>
    </form>
</section>
