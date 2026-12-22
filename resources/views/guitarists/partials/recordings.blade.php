<section class="panel" aria-labelledby="recordings-title">
    <h2 id="recordings-title">Recordings</h2>

    <ul class="profile-list">
        @forelse ($profile['recordings'] as $recording)
            <li class="profile-recording profile-recording-card" id="recording-{{ $recording['id'] }}">
                <div class="recording-header">
                    <div class="recording-heading">
                        <div class="backing-track-meta">
                            <h3>{{ $recording['title'] }}</h3>
                            @if (filled($recording['bpm']))
                                <span class="backing-track-tempo">{{ $recording['bpm'] }} BPM</span>
                            @endif
                        </div>
                    </div>
                    @if ($recording['copyright_blocked'] ?? false)
                        <p class="copyright-restriction" role="status">This audio is unavailable due to a copyright restriction.</p>
                    @else
                        <div class="recording-controls">
                            <audio controls preload="{{ $loop->first ? 'metadata' : 'none' }}"
                                src="{{ $recording['audio_url'] }}" data-play-url="{{ $recording['play_url'] }}" aria-label="{{ $recording['title'] }}"></audio>
                            @if ($recording['wav_url'] ?? null)
                                <a class="button button-quiet wav-download" href="{{ $recording['wav_url'] }}" aria-label="Download WAV for {{ $recording['title'] }}">Download WAV</a>
                            @endif
                        </div>
                    @endif
                </div>
                @if (filled($recording['description']))
                    <p class="recording-description profile-copy">{{ $recording['description'] }}</p>
                @endif
                @if (filled($recording['track_type']) || filled($recording['genre']))
                    <p class="backing-track-classification">
                        @if (filled($recording['track_type']))
                            {{ ['song' => 'Song', 'drum_loop' => 'Drum loop', 'full_backing_track' => 'Full-band track'][$recording['track_type']] ?? 'Other' }}
                        @endif
                        @if (filled($recording['track_type']) && filled($recording['genre'])) <span aria-hidden="true">·</span> @endif
                        @if (filled($recording['genre'])) {{ $recording['genre'] }} @endif
                    </p>
                @endif
                @if (filled($recording['tuning']) || filled($recording['musical_key']) || filled($recording['gear']))
                    <dl class="recording-metadata">
                        @foreach (['tuning' => 'Tuning', 'musical_key' => 'Key', 'gear' => 'Gear'] as $field => $label)
                            @if (filled($recording[$field]))
                                <div>
                                    <dt>{{ $label }}</dt>
                                    <dd class="profile-copy">{{ $recording[$field] }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                @endif
                <div class="recording-footer">
                    <div class="recording-related">
                        @if (! empty($recording['backing_track_battles']))
                            <div class="recording-associated-battles">
                                <span>Used in</span>
                                @foreach ($recording['backing_track_battles'] as $battle)
                                    <a href="{{ $battle['url'] }}">{{ '@'.$battle['challenger'] }} vs {{ '@'.$battle['challenged'] }}</a>
                                @endforeach
                            </div>
                        @endif
                        <a class="copyright-report-link" href="{{ route('copyright-reports.create', ['recording' => $recording['id']]) }}">Report copyright issue</a>
                    </div>
                    <div class="recording-actions" aria-label="Recording activity">
                        <span class="recording-action-item">{{ number_format($recording['play_count']) }} {{ Str::plural('play', $recording['play_count']) }}</span>
                        @if (auth()->user()?->isActiveGuitarist() && auth()->id() !== $guitarist->id)
                            <form class="recording-like-action" method="post" action="{{ $recording['like_url'] }}" data-submit="reload">
                                @csrf
                                @if ($recording['liked_by_viewer']) @method('DELETE') @endif
                                <button class="recording-action-item recording-like" type="submit"
                                    aria-label="{{ $recording['liked_by_viewer'] ? 'Unlike' : 'Like' }} recording, {{ $recording['like_count'] }} {{ Str::plural('like', $recording['like_count']) }}"
                                    aria-pressed="{{ $recording['liked_by_viewer'] ? 'true' : 'false' }}">
                                    <x-rock-on-icon :count="$recording['like_count']" />
                                    <span>{{ number_format($recording['like_count']) }}</span>
                                </button>
                            </form>
                        @else
                            <span class="recording-action-item" aria-label="{{ $recording['like_count'] }} {{ Str::plural('like', $recording['like_count']) }}">
                                <x-rock-on-icon :count="$recording['like_count']" />
                                {{ number_format($recording['like_count']) }}
                            </span>
                        @endif
                    </div>
                </div>
                @if ($managing ?? false)
                    @if (! empty($recording['backing_track_battles']))
                        <p class="hint">Existing battles keep their licensed backing track and attribution if you remove this recording or delete your account.</p>
                    @endif
                    <details class="recording-manage">
                        <summary class="button button-secondary">Edit recording</summary>
                        <form class="stack" method="post"
                            action="{{ route('guitarists.recordings.update', ['guitarist' => $guitarist->username, 'recording' => $recording['id']]) }}"
                            data-submit="reload">
                            @csrf
                            @method('PATCH')
                            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                            @include('guitarists.partials.recording-fields', ['recording' => $recording])
                            <button class="button button-primary" type="submit">Save recording</button>
                        </form>
                        <form class="stack" method="post"
                            action="{{ route('guitarists.recordings.destroy', ['guitarist' => $guitarist->username, 'recording' => $recording['id']]) }}"
                            data-submit="reload" data-confirm="Remove this recording from your profile and future backing track choices? Existing battle use keeps its audio and attribution.">
                            @csrf
                            @method('DELETE')
                            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                            <button class="button button-quiet" type="submit">Remove recording</button>
                        </form>
                    </details>
                @endif
            </li>
        @empty
            <li class="empty">No recordings published yet.</li>
        @endforelse
    </ul>
</section>
