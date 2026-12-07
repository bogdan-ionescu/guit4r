@extends('layouts.guit4r')

@section('title', '@'.$profile['username'])

@section('content')
    <header class="section-header directory-header">
        <a class="back-link" href="{{ route('battles.index') }}">← All battles</a>
        <div class="profile-heading">
            <x-player-avatar :guitarist="$guitarist" />
            <h1>{{ '@'.$profile['username'] }}</h1>
        </div>
    </header>
    @can('manage', $guitarist)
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
    @endcan
    <div class="profile-grid">
        <section class="panel" aria-labelledby="recordings-title">
            <h2 id="recordings-title">Recordings</h2>
            <ul class="profile-list">
                @forelse ($profile['recordings'] as $recording)
                    <li>
                        <h3>{{ $recording['title'] }}</h3>
                        <audio controls preload="none" src="{{ $recording['audio_url'] }}" aria-label="{{ $recording['title'] }}"></audio>
                    </li>
                @empty
                    <li class="empty">No recordings published yet.</li>
                @endforelse
            </ul>
        </section>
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
