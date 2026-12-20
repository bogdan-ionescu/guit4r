@extends('layouts.guit4r')

@section('title', 'Backing Tracks')

@section('content')
    <header class="directory-header backing-tracks-header">
        <h1>Backing Tracks</h1>
        <p>Find a groove, then bring your guitar.</p>
    </header>

    @foreach ($sections as $section)
        <section class="backing-track-section" aria-labelledby="backing-track-section-{{ $section['slug'] }}">
            <header class="backing-track-section-heading">
                <h2 id="backing-track-section-{{ $section['slug'] }}">{{ $section['title'] }}</h2>
                <p>{{ $section['description'] }}</p>
            </header>
            <ul class="backing-track-grid">
                @foreach ($section['tracks'] as $track)
                    <li class="backing-track-card">
                        <div class="backing-track-meta">
                            <h3>{{ $track['title'] }}</h3>
                            <span class="backing-track-tempo">{{ $track['bpm'] }} BPM</span>
                        </div>
                        @php($playerId = 'drum-loop-'.$section['slug'].'-'.$loop->index)
                        <div class="backing-track-controls">
                            <audio id="{{ $playerId }}" preload="none" src="{{ $track['src'] }}"></audio>
                            <button class="button button-secondary play" type="button"
                                aria-label="Play {{ $track['bpm'] }} BPM {{ $track['title'] }}"
                                aria-controls="{{ $playerId }}" data-play="{{ $playerId }}"
                                data-play-group="backing-tracks" data-play-label="{{ $track['bpm'] }} BPM {{ $track['title'] }}">Play</button>
                            <a class="button button-quiet backing-track-download" href="{{ $track['src'] }}"
                                download="{{ $track['file'] }}" aria-label="Download {{ $track['bpm'] }} BPM {{ $track['title'] }} WAV"
                                title="Download WAV">
                                Download WAV
                            </a>
                            <p class="audio-error hint" role="status" hidden></p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
@endsection
