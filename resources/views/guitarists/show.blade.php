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
            @can('manage', $guitarist)
                <a class="button button-secondary" href="{{ route('guitarists.manage', $guitarist->username) }}">Manage profile</a>
            @else
                @if (filled(auth()->user()?->username))
                    <a class="button button-primary" href="{{ route('battles.index', ['opponent' => $guitarist->username], absolute: false) }}">Challenge</a>
                @endif
            @endcan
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
    <div class="stack">
        @include('guitarists.partials.recordings')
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
        @include('guitarists.partials.attribution')
    </div>
@endsection
