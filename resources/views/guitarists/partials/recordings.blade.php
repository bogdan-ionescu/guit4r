<section class="panel" aria-labelledby="recordings-title">
    <h2 id="recordings-title">Recordings</h2>

    <ul class="profile-list">
        @forelse ($profile['recordings'] as $recording)
            <li class="profile-recording">
                <div class="recording-header">
                    <div>
                        <h3>{{ $recording['title'] }}</h3>
                        <span class="hint">{{ number_format($recording['play_count']) }} {{ Str::plural('play', $recording['play_count']) }}</span>
                    </div>
                    <div class="recording-controls">
                        <audio controls preload="{{ $loop->first ? 'metadata' : 'none' }}"
                            src="{{ $recording['audio_url'] }}" data-play-url="{{ $recording['play_url'] }}" aria-label="{{ $recording['title'] }}"></audio>
                        @if ($recording['wav_url'] ?? null)
                            <a class="button button-quiet wav-download" href="{{ $recording['wav_url'] }}" aria-label="Download WAV for {{ $recording['title'] }}">Download WAV</a>
                        @endif
                    </div>
                </div>
                @if (filled($recording['description']))
                    <p class="recording-description profile-copy">{{ $recording['description'] }}</p>
                @endif
                @if (filled($recording['tuning']) || filled($recording['gear']))
                    <dl class="recording-metadata">
                        @foreach (['tuning' => 'Tuning', 'gear' => 'Gear'] as $field => $label)
                            @if (filled($recording[$field]))
                                <div>
                                    <dt>{{ $label }}</dt>
                                    <dd class="profile-copy">{{ $recording[$field] }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                @endif
                @if ($managing ?? false)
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
                            data-submit="reload">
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
