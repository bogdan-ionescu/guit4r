<!doctype html>
<html lang="en">
<head>
    @if (request()->routeIs('password.reset') || (request()->routeIs('signup') && request()->has('invite')))
        <meta name="referrer" content="no-referrer">
    @else
        <script async src="https://www.googletagmanager.com/gtm.js?id=GTM-523WJGXC"></script>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag() { dataLayer.push(arguments); }
            gtag('js', new Date());
        </script>
        @php
            $posthogToken = trim((string) config('posthog.project_token')) ?: trim((string) config('posthog.api_key'));
            $posthogHost = trim((string) config('posthog.host'));
        @endphp
        @if (config('posthog.enabled') && str_starts_with($posthogToken, 'phc_') && $posthogHost !== '')
            <meta name="posthog-project" content="{{ $posthogToken }}" data-host="{{ $posthogHost }}">
        @endif
    @endif
    <meta charset="utf-8">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="16x16 32x32 48x48">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · GUIT4R</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <nav class="shell nav" aria-label="Main">
            <a class="wordmark" href="{{ route('battles.index') }}" aria-label="GUIT4R battles">
                <img src="{{ asset('guit4r-wordmark.png') }}" width="2306" height="700" alt="">
            </a>
            <a class="nav-link battles-nav-link" href="{{ route('battles.index') }}" @if(request()->routeIs('battles.index')) aria-current="page" @endif>Battles</a>
            <a class="nav-link members-nav-link" href="{{ route('guitarists.index', absolute: false) }}" @if(request()->routeIs('guitarists.index')) aria-current="page" @endif>Members</a>
            @if (auth()->user()?->isActiveGuitarist())
                <a class="nav-link invitations-nav-link" href="{{ route('guitarists.manage', ['guitarist' => auth()->user()->username, 'section' => 'invitations'], absolute: false) }}"
                    @if (request()->routeIs('guitarists.manage') && request()->query('section') === 'invitations') aria-current="page" @endif>Invitations</a>
            @endif
            <div class="account">
                @auth
                    @if (filled(auth()->user()->username))
                        <a class="nav-link" href="{{ route('guitarists.show', auth()->user()->username) }}">
                            <span class="desktop-handle">{{ '@'.auth()->user()->username }}</span>
                            <span class="mobile-profile">Profile</span>
                        </a>
                    @endif
                    @php($unreadNotificationsCount = $unreadNotificationsCount ?? auth()->user()->unreadNotifications()->count())
                    <a class="nav-link notification-bell" href="{{ route('notifications.index') }}"
                        aria-label="{{ $unreadNotificationsCount ? "Notifications, {$unreadNotificationsCount} unread" : 'Notifications' }}"
                        @if (request()->routeIs('notifications.index')) aria-current="page" @endif>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
                        </svg>
                        @if ($unreadNotificationsCount)
                            <span class="notifications-count" aria-hidden="true">{{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}</span>
                        @endif
                    </a>
                    <form method="post" action="{{ route('logout') }}">
                        @csrf
                        <button class="button button-quiet" type="submit">Sign out</button>
                    </form>
                @else
                    <a class="nav-link" href="{{ route('login', ['next' => request()->getPathInfo()]) }}">Sign in</a>
                    <a class="button button-primary" href="{{ route('signup') }}">Sign up</a>
                @endauth
            </div>
        </nav>
    </header>
    <main class="shell page" id="main">
        @yield('content')
    </main>
</body>
</html>
