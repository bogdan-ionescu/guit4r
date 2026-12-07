@extends('layouts.guit4r')

@section('title', '@'.$profile['username'])

@section('content')
    <header class="section-header directory-header">
        <a class="back-link" href="{{ route('battles.index') }}">← All battles</a>
        <h1>{{ '@'.$profile['username'] }}</h1>
    </header>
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
