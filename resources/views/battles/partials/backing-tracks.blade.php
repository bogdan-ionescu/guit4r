@if ($backingTracks->isNotEmpty() || $isBattlePlayer)
    <section class="panel battle-backing-tracks" aria-labelledby="battle-backing-tracks-title">
        <div class="section-title">
            <h2 id="battle-backing-tracks-title">Backing tracks</h2>
            @if ($backingTracks->isNotEmpty())
                <x-copyright-report-link :href="route('copyright-reports.create', ['battle' => $battle->id], absolute: false)" />
            @endif
        </div>
        @if ($hasBlockedBackingTracks)
            <p class="copyright-restriction" role="status">A backing track in this battle is unavailable due to a copyright restriction. Battle audio playback and new takes are disabled while the restriction applies.</p>
        @endif
        @if ($backingTracks->isNotEmpty())
            <ul class="profile-list">
                @foreach ($backingTracks as $track)
                    @php($playerId = 'battle-backing-track-'.$track['id'])
                    <li class="profile-recording battle-backing-track">
                        <div class="battle-backing-track-main">
                            <div class="battle-backing-track-info">
                                <div class="battle-backing-track-title">
                                    <h3>{{ $track['title'] }}</h3>
                                    @if (filled($track['bpm']))
                                        <span class="backing-track-tempo">{{ $track['bpm'] }} BPM</span>
                                    @endif
                                </div>
                                @if (filled($track['description']))
                                    <p class="muted">{{ $track['description'] }}</p>
                                @endif
                                @if (filled($track['tuning']) || filled($track['musical_key']) || filled($track['gear']))
                                    <dl class="backing-track-details">
                                        @if (filled($track['tuning'])) <div><dt>Tuning</dt><dd>{{ $track['tuning'] }}</dd></div> @endif
                                        @if (filled($track['musical_key'])) <div><dt>Key</dt><dd>{{ $track['musical_key'] }}</dd></div> @endif
                                        @if (filled($track['gear'])) <div><dt>Gear</dt><dd>{{ $track['gear'] }}</dd></div> @endif
                                    </dl>
                                @endif
                                @if ($track['author_url'])
                                    <p class="muted hint">By <a href="{{ $track['author_url'] }}">{{ '@'.$track['author_username'] }}</a></p>
                                @else
                                    <p class="muted hint">By {{ '@'.$track['author_username'] }}</p>
                                @endif
                            </div>
                            <div class="battle-backing-track-actions">
                                @if ($track['copyright_blocked'])
                                    <p class="copyright-restriction">This backing track is unavailable due to a copyright restriction.</p>
                                @else
                                    <div class="battle-backing-track-controls">
                                    <audio id="{{ $playerId }}" preload="none" src="{{ $track['audio_url'] }}" data-play-url="{{ $track['play_url'] }}"></audio>
                                    <button class="button button-secondary play" type="button" aria-label="Play {{ $track['title'] }}"
                                        aria-controls="{{ $playerId }}" data-play="{{ $playerId }}" data-play-group="backing-tracks"
                                        data-play-label="{{ $track['title'] }}">Play</button>
                                    <a class="button button-quiet wav-download" href="{{ $track['download_url'] }}">Download WAV</a>
                                    <p class="audio-error hint" role="status" hidden></p>
                                    </div>
                                @endif
                                @if ($isBattlePlayer && ! $hasSubmissions)
                                    <form class="battle-backing-track-remove" method="post" action="{{ route('battle-backing-tracks.destroy', ['battle' => $battle, 'recording' => $track['id']], absolute: false) }}" data-submit="reload" data-confirm="Remove this backing track from the battle?">
                                        @csrf
                                        @method('DELETE')
                                        <button class="button button-quiet" type="submit">Remove</button>
                                        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                                    </form>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="empty">No backing tracks are attached.</p>
        @endif

        @if ($canAttachBackingTracks)
            @if ($eligibleBackingTracks->isNotEmpty())
                <form class="backing-track-attach-form" method="post" action="{{ route('battle-backing-tracks.store', $battle, absolute: false) }}" data-submit="reload">
                    @csrf
                    <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                    <div class="field">
                        <label for="battle-backing-track">Add a backing track</label>
                        <select id="battle-backing-track" name="recording_id" required>
                            <option value="">Choose a member backing track</option>
                            @foreach ($eligibleBackingTracks as $recording)
                                <option value="{{ $recording->id }}">{{ $recording->title }} · {{ '@'.$recording->owner->username }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button class="button button-secondary" type="submit">Attach backing track</button>
                </form>
            @elseif ($backingTracks->isEmpty())
                <p class="muted hint">No member backing tracks are available to add yet.</p>
            @endif
            @if ($hasSubmissions)
                <p class="muted hint">Attached backing tracks cannot be removed after a take has been submitted.</p>
            @endif
        @endif
    </section>
@endif
