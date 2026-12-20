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
            @auth
                @php($unreadNotificationsCount = $unreadNotificationsCount ?? auth()->user()->unreadNotifications()->count())
            @endauth
            <a class="wordmark" href="{{ route('home') }}" aria-label="GUIT4R home">
                <img src="{{ asset('guit4r-wordmark.png') }}" width="2306" height="700" alt="">
            </a>
            @auth
                @if (filled(auth()->user()->username))
                    <a class="mobile-user-link" href="{{ route('guitarists.show', auth()->user()->username) }}" aria-label="Your profile, {{ '@'.auth()->user()->username }}">{{ '@'.auth()->user()->username }}</a>
                @endif
            @endauth
            <div class="nav-links">
                <a class="nav-link battles-nav-link" href="{{ route('battles.index') }}"
                    @if(request()->routeIs('battles.index')) aria-current="page" @endif
                    @if ($pendingMyBattleActionsCount) aria-label="Battles, {{ $pendingMyBattleActionsCount }} pending {{ Str::plural('action', $pendingMyBattleActionsCount) }}" @endif>
                    Battles
                    @if ($pendingMyBattleActionsCount)
                        <span class="notifications-count" aria-hidden="true">{{ $pendingMyBattleActionsCount > 99 ? '99+' : $pendingMyBattleActionsCount }}</span>
                    @endif
                </a>
                <a class="nav-link members-nav-link" href="{{ route('members.index', absolute: false) }}"
                    @if(request()->routeIs('members.index')) aria-current="page" @endif
                    @if ($pendingMembersCount) aria-label="Members, {{ $pendingMembersCount }} pending {{ Str::plural('member', $pendingMembersCount) }}" @endif>
                    Members
                    @if ($pendingMembersCount)
                        <span class="notifications-count" aria-hidden="true">{{ $pendingMembersCount > 99 ? '99+' : $pendingMembersCount }}</span>
                    @endif
                </a>
                <a class="nav-link backing-tracks-nav-link" href="{{ route('backing-tracks.index') }}"
                    @if (request()->routeIs('backing-tracks.*')) aria-current="page" @endif>Backing tracks</a>
                @if (auth()->user()?->isActiveGuitarist())
                    <a class="nav-link invitations-nav-link" href="{{ route('guitarists.manage', ['guitarist' => auth()->user()->username, 'section' => 'invitations'], absolute: false) }}"
                        @if (request()->routeIs('guitarists.manage') && request()->query('section') === 'invitations') aria-current="page" @endif>Invitations</a>
                @endif
            </div>
            @if (auth()->user()?->isActiveGuitarist())
                <a class="button button-primary nav-start-battle" href="{{ route('battles.create', absolute: false) }}">Start a battle <span aria-hidden="true">→</span></a>
            @endif
            <div class="account">
                @auth
                    @if (filled(auth()->user()->username))
                        <a class="nav-link" href="{{ route('guitarists.show', auth()->user()->username) }}">
                            <span class="desktop-handle">{{ '@'.auth()->user()->username }}</span>
                            <span class="mobile-profile">Profile</span>
                        </a>
                    @endif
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
            @auth
                <a class="nav-link notification-bell mobile-notification-bell" href="{{ route('notifications.index') }}"
                    aria-label="{{ $unreadNotificationsCount ? "Notifications, {$unreadNotificationsCount} unread" : 'Notifications' }}"
                    @if (request()->routeIs('notifications.index')) aria-current="page" @endif>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
                    </svg>
                    @if ($unreadNotificationsCount)
                        <span class="notifications-count" aria-hidden="true">{{ $unreadNotificationsCount > 99 ? '99+' : $unreadNotificationsCount }}</span>
                    @endif
                </a>
            @endauth
            <details class="mobile-account-menu" data-mobile-menu>
                <summary aria-label="Open site menu">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                        <path d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </summary>
                <button class="mobile-menu-backdrop" type="button" tabindex="-1" aria-hidden="true" data-close-mobile-menu></button>
                <div class="mobile-account-menu-panel" role="dialog" aria-modal="true" aria-label="Site menu">
                    <header class="mobile-menu-heading">
                        <span>{{ auth()->user()?->username ? '@'.auth()->user()->username : 'GUIT4R' }}</span>
                        <button class="mobile-menu-close" type="button" aria-label="Close menu" data-close-mobile-menu>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18" /></svg>
                        </button>
                    </header>
                    @if (auth()->guest())
                        <a class="button button-primary mobile-menu-cta" href="{{ route('signup') }}">Sign up <span aria-hidden="true">→</span></a>
                    @endif
                    <nav class="mobile-menu-links" aria-label="Mobile">
                        <a href="{{ route('battles.index') }}">Battles @if ($pendingMyBattleActionsCount)<span class="notifications-count">{{ $pendingMyBattleActionsCount > 99 ? '99+' : $pendingMyBattleActionsCount }}</span>@endif</a>
                        <a href="{{ route('members.index', absolute: false) }}" @if ($pendingMembersCount) aria-label="Members, {{ $pendingMembersCount }} pending {{ Str::plural('member', $pendingMembersCount) }}" @endif>
                            Members
                            @if ($pendingMembersCount)
                                <span class="notifications-count" aria-hidden="true">{{ $pendingMembersCount > 99 ? '99+' : $pendingMembersCount }}</span>
                            @endif
                        </a>
                        <a href="{{ route('backing-tracks.index') }}" @if (request()->routeIs('backing-tracks.*')) aria-current="page" @endif>Backing tracks</a>
                        @if (auth()->user()?->isActiveGuitarist())
                            <a href="{{ route('guitarists.manage', ['guitarist' => auth()->user()->username, 'section' => 'invitations'], absolute: false) }}">Invitations</a>
                        @endif
                        @auth
                            @if (filled(auth()->user()->username))
                                <a href="{{ route('guitarists.show', auth()->user()->username) }}">Profile</a>
                            @endif
                        @else
                            <a href="{{ route('login', ['next' => request()->getPathInfo()]) }}">Sign in</a>
                        @endauth
                    </nav>
                    @auth
                        <form class="mobile-menu-signout" method="post" action="{{ route('logout') }}">
                            @csrf
                            <button class="button button-quiet" type="submit">Sign out</button>
                        </form>
                    @endauth
                </div>
            </details>
        </nav>
    </header>
    <main class="shell page" id="main">
        @yield('content')
    </main>
</body>
</html>
