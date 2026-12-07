@extends('layouts.guit4r')

@section('title', '@'.$profile['username'])

@section('content')
    <header class="section-header directory-header">
        <a class="back-link" href="{{ route('battles.index') }}">← All battles</a>
        <div class="profile-identity">
            <div class="profile-heading">
                <x-player-avatar :guitarist="$guitarist" />
                <h1>{{ '@'.$profile['username'] }}</h1>
            </div>
            @if (filled(auth()->user()?->username) && ! auth()->user()->is($guitarist))
                <a class="button button-primary" href="{{ route('battles.index', ['opponent' => $guitarist->username], absolute: false) }}">Challenge</a>
            @endif
        </div>
        @if (filled($profile['location']) || filled($profile['external_url']))
            <div class="profile-public-details">
                @if (filled($profile['location']))
                    <span class="muted">{{ $profile['location'] }}</span>
                @endif
                @if (filled($profile['external_url']))
                    <a href="{{ $profile['external_url'] }}">{{ $profile['external_url'] }}</a>
                @endif
            </div>
        @endif
        @if (filled($profile['bio']))
            <p class="profile-copy profile-bio">{{ $profile['bio'] }}</p>
        @endif
    </header>
    @can('manage', $guitarist)
        <div class="profile-grid profile-settings">
            @include('guitarists.partials.edit-profile')
            <section class="panel profile-photo-panel" aria-labelledby="profile-photo-title">
                <h2 id="profile-photo-title">Edit profile photo</h2>
                <form class="stack" method="post" action="{{ route('guitarists.avatar.store', $guitarist->username) }}"
                    enctype="multipart/form-data" data-submit="reload">
                    @csrf
                    <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                    <div class="field">
                        <label for="profile-photo">Profile photo</label>
                        <input type="file" id="profile-photo" name="avatar" accept="image/jpeg,image/png,image/webp"
                            aria-describedby="profile-photo-help" required>
                        <p class="muted hint" id="profile-photo-help">JPEG, PNG, or WebP up to 2 MB.</p>
                    </div>
                    <button class="button button-primary" type="submit">Save photo</button>
                </form>
                @if ($profile['avatar_url'])
                    <form method="post" action="{{ route('guitarists.avatar.destroy', $guitarist->username) }}" data-submit="reload">
                        @csrf
                        @method('DELETE')
                        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                        <button class="button button-secondary" type="submit">Remove photo</button>
                    </form>
                @endif
            </section>
        </div>
    @endcan
    <div class="stack">
        @include('guitarists.partials.attribution')
        @include('guitarists.partials.recordings')
        @can('manage', $guitarist)
            @include('guitarists.partials.invitations')
        @endcan
        <section class="panel" aria-labelledby="completed-title">
            <h2 id="completed-title">Completed battles</h2>
            <ul class="profile-list">
                @forelse ($profile['completed_battles'] as $completed)
                    <li><a href="{{ $completed['url'] }}">Battle #{{ $completed['id'] }}</a></li>
                @empty
                    <li class="empty">No completed battles yet.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
