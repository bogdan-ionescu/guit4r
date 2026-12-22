@extends('layouts.guit4r')

@section('title', 'Backing Tracks')

@section('content')
    <header class="directory-header backing-tracks-header">
        <h1>Backing Tracks</h1>
        <p>Find a groove, then bring your guitar.</p>
    </header>

    <nav class="filters backing-track-filters" aria-label="Filter backing tracks">
        @foreach (['all' => 'All', 'song' => 'Songs', 'drum_loop' => 'Drum Loops', 'full_backing_track' => 'Full-band tracks', 'other' => 'Other'] as $value => $label)
            <a class="button {{ $type === $value ? 'button-primary' : 'button-secondary' }}"
                href="{{ route('backing-tracks.index', ['type' => $value], absolute: false) }}"
                @if ($type === $value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <section class="backing-track-section" aria-label="Available backing tracks">
        @if ($memberRecordings->isNotEmpty())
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
                        @if ((filled($recording->track_type) && $type !== $recording->track_type) || filled($recording->genre))
                            <p class="backing-track-classification">
                                @if (filled($recording->track_type) && $type !== $recording->track_type)
                                    {{ ['song' => 'Song', 'drum_loop' => 'Drum loop', 'full_backing_track' => 'Full-band track'][$recording->track_type] ?? 'Other' }}
                                @endif
                                @if (filled($recording->track_type) && $type !== $recording->track_type && filled($recording->genre)) <span aria-hidden="true">·</span> @endif
                                @if (filled($recording->genre)) {{ $recording->genre }} @endif
                            </p>
                        @endif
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
                            <x-copyright-report-link :href="route('copyright-reports.create', ['recording' => $recording->id], absolute: false)" />
                        </div>
                        @if ($recording->battles->isNotEmpty())
                            <div class="backing-track-battles">
                                <span>Used in</span>
                                @foreach ($recording->battles as $battle)
                                    <a href="{{ route('battles.show', $battle, absolute: false) }}">{{ '@'.$battle->challenger->username }} vs {{ '@'.$battle->challenged->username }}</a>
                                @endforeach
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="empty">No backing tracks in this category yet.</p>
        @endif
    </section>
@endsection
