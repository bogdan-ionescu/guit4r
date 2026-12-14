@extends('layouts.guit4r')

@section('title', 'Notifications')

@section('content')
    <header class="directory-header notifications-heading">
        <h1>Notifications</h1>
        @if ($unreadNotificationsCount)
            <form method="post" action="{{ route('notifications.read-all') }}">
                @csrf
                <button class="button button-secondary" type="submit">Mark all as read</button>
            </form>
        @endif
    </header>

    <ul class="notification-list" aria-label="Notifications">
        @forelse ($notifications as $notification)
            <li @class(['panel', 'notification-item', 'notification-unread' => ! $notification->read_at])>
                <form method="post" action="{{ route('notifications.open', $notification->id) }}">
                    @csrf
                    <button class="notification-open" type="submit">
                        <span class="notification-title">{{ $notification->data['title'] }}</span>
                        @if (! $notification->read_at)
                            <span class="notification-new">New</span>
                        @endif
                        <span class="notification-message">{{ $notification->data['message'] }}</span>
                        <time class="hint" datetime="{{ $notification->created_at->toIso8601String() }}">
                            {{ $notification->created_at->utc()->format('M j, Y · H:i') }} UTC
                        </time>
                    </button>
                </form>
            </li>
        @empty
            <li class="panel empty">No notifications yet.</li>
        @endforelse
    </ul>

    @if ($notifications->hasPages())
        <nav class="pagination" aria-label="Notification pages">
            @if ($notifications->previousPageUrl()) <a class="button button-secondary" href="{{ $notifications->previousPageUrl() }}">Previous</a> @endif
            @if ($notifications->nextPageUrl()) <a class="button button-secondary" href="{{ $notifications->nextPageUrl() }}">Next</a> @endif
        </nav>
    @endif
@endsection
