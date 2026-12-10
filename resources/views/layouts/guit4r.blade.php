<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · GUIT4R</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <nav class="shell nav" aria-label="Main">
            <a class="wordmark" href="{{ route('battles.index') }}" aria-label="GUIT4R battles">GUIT<span class="wordmark-four">4</span>R<span class="brand-dot">.</span></a>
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
