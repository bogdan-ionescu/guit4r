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

    @if ($memberRecordings->isNotEmpty())
        <section class="backing-track-section" aria-labelledby="backing-track-section-members">
            <header class="backing-track-section-heading">
                <h2 id="backing-track-section-members">Member backing tracks</h2>
                <p>Tracks shared by GUIT4R members for use in battles.</p>
            </header>
            <ul class="backing-track-grid">
                @foreach ($memberRecordings as $recording)
                    @php($playerId = 'member-backing-track-'.$recording->public_id)
                    <li class="backing-track-card">
                        <div class="backing-track-meta">
                            <h3>{{ $recording->title }}</h3>
                            @if (filled($recording->bpm))
                                <span class="backing-track-tempo">{{ $recording->bpm }} BPM</span>
                            @endif
                        </div>
                        @if (filled($recording->description))
                            <p class="muted">{{ $recording->description }}</p>
                        @endif
                        @if (filled($recording->tuning) || filled($recording->musical_key) || filled($recording->gear))
                            <dl class="backing-track-details">
                                @if (filled($recording->tuning)) <div><dt>Tuning</dt><dd>{{ $recording->tuning }}</dd></div> @endif
                                @if (filled($recording->musical_key)) <div><dt>Key</dt><dd>{{ $recording->musical_key }}</dd></div> @endif
                                @if (filled($recording->gear)) <div><dt>Gear</dt><dd>{{ $recording->gear }}</dd></div> @endif
                            </dl>
                        @endif
                        <p class="backing-track-author">By <a href="{{ route('guitarists.show', $recording->owner->username, absolute: false) }}">{{ '@'.$recording->owner->username }}</a></p>
                        <div class="backing-track-controls">
                            <audio id="{{ $playerId }}" preload="none" src="{{ route('recording-audio.show', $recording, absolute: false) }}"
                                data-play-url="{{ route('recording-audio.plays', $recording, absolute: false) }}"></audio>
                            <button class="button button-secondary play" type="button" aria-label="Play {{ $recording->title }}"
                                aria-controls="{{ $playerId }}" data-play="{{ $playerId }}" data-play-group="backing-tracks"
                                data-play-label="{{ $recording->title }}">Play</button>
                            <a class="button button-quiet backing-track-download" href="{{ route('recording-audio.download', $recording, absolute: false) }}">Download WAV</a>
                        </div>
                        @if ($recording->battles->isNotEmpty())
                            <div class="backing-track-battles">
                                <span>Used in</span>
                                @foreach ($recording->battles as $battle)
                                    <a href="{{ route('battles.show', $battle, absolute: false) }}">{{ '@'.$battle->challenger->username }} vs {{ '@'.$battle->challenged->username }}</a>
                                @endforeach
                            </div>
                        @endif
                        <a class="copyright-report-link" href="{{ route('copyright-reports.create', ['recording' => $recording->id]) }}">Report copyright issue</a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
