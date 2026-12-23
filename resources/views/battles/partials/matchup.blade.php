<section class="panel faceoff" aria-label="Head-to-head matchup">
    @if ($data['result'])
        <div class="faceoff-result-header">
            <h2 id="result-title">Battle result</h2>
            @if ($data['vote_count'] > 0)
                <a class="button button-secondary" href="{{ route('battles.votes', $battle, absolute: false) }}">View individual votes ({{ $data['vote_count'] }})</a>
            @endif
        </div>
        @if ($data['result']['outcome'] !== 'winner')
            <p class="faceoff-outcome">{{ $data['result']['outcome'] === 'draw' ? 'Draw' : 'No votes' }}</p>
        @endif
    @endif

    <div class="faceoff-players">
        <x-battle-backdrops :challenger="$battle->challenger" :opponent="$battle->challenged" />
        @foreach (['challenger' => 'Challenger', 'challenged' => 'Opponent'] as $role => $label)
            @php
                $participant = $data['participants'][$role];
                $guitarist = $role === 'challenger' ? $battle->challenger : $battle->challenged;
                $id = $guitarist->id;
                $winner = $data['result']['winner_id'] ?? null;
                $total = $data['result']['totals'][$id] ?? null;
                $isNext = ($next['guitarist_id'] ?? null) === $id;
            @endphp

            @if (! $loop->first)
                <span class="faceoff-versus">VS</span>
            @endif

            <section @class(['faceoff-player', 'faceoff-winner' => $winner === $id, 'faceoff-player-next' => $isNext]) aria-labelledby="{{ $role }}-role {{ $role }}-handle">
                <x-player-avatar :guitarist="$guitarist"
                    :class="$loop->first ? 'battle-hero-avatar battle-hero-avatar-left' : 'battle-hero-avatar battle-hero-avatar-right'" />
                <div class="faceoff-player-details">
                    <p class="player-role" id="{{ $role }}-role">{{ $label }}</p>
                    <h2 class="player-handle" id="{{ $role }}-handle">
                        @if ($participant['profile_url'])
                            <a href="{{ $participant['profile_url'] }}">{{ $names[$id] }}</a>
                        @else
                            {{ $names[$id] }}
                        @endif
                    </h2>
                    @if ($isNext)
                        <p><span class="faceoff-turn">Up next · Round {{ $next['round'] }}</span></p>
                    @endif
                    @if ($total !== null)
                        <p class="player-points">{{ $total }} {{ $total === 1 ? 'point' : 'points' }}</p>
                        @if ($winner === $id)
                            <p><span class="winner-mark">Winner</span></p>
                        @endif
                    @endif
                </div>
            </section>
        @endforeach
    </div>

    @if ($replacementRequest)
        @php
            $replacementRequester = $replacementRequest->requester;
            $replacementSubmission = $replacementRequest->submission;
            $canApproveReplacement = in_array($state, [\App\Models\Battle::IN_PROGRESS, \App\Models\Battle::VOTING], true)
                && ! $hasBlockedBackingTracks && ! $replacementSubmission->isCopyrightBlocked();
        @endphp
        <section class="take-replacement-request" aria-labelledby="take-replacement-request-title">
            @if ($viewerId === $replacementRequest->requester_id)
                <div>
                    <h2 id="take-replacement-request-title">Replacement awaiting approval</h2>
                    <p class="hint">Your original take stays in the battle until your opponent approves this replacement.</p>
                </div>
                <form method="post" action="{{ route('battle-submission-replacements.cancel', [$battle, $replacementRequest], absolute: false) }}" data-submit="reload">
                    @csrf
                    <button class="button button-quiet" type="submit">Cancel request</button>
                </form>
            @else
                <div class="take-replacement-copy">
                    <h2 id="take-replacement-request-title">{{ '@'.$replacementRequester->username }} requested a take replacement</h2>
                    <p class="hint">Listen to the proposed take. Approving replaces the current take; declining keeps it.</p>
                </div>
                @if ($canApproveReplacement)
                    @php
                        $replacementAudioUrl = route('battle-submission-replacements.audio', [$battle, $replacementRequest], absolute: false);
                    @endphp
                @else
                    <p class="copyright-restriction take-replacement-restriction" role="status">A copyright restriction currently prevents approval. You can still decline the request.</p>
                @endif
                <div class="take-replacement-actions">
                    @if ($canApproveReplacement)
                        <audio id="replacement-audio-{{ $replacementRequest->id }}" preload="none" src="{{ $replacementAudioUrl }}"></audio>
                        <div class="take-replacement-preview">
                            <button class="button button-secondary play" type="button" aria-label="Play proposed take replacement"
                                aria-controls="replacement-audio-{{ $replacementRequest->id }}" data-play="replacement-{{ $replacementRequest->id }}"
                                data-play-label="proposed take">Play</button>
                        </div>
                        <div class="button-row take-replacement-decisions">
                            <form method="post" action="{{ route('battle-submission-replacements.approve', [$battle, $replacementRequest], absolute: false) }}" data-submit="reload">
                                @csrf
                                <button class="button button-primary" type="submit">Approve replacement</button>
                            </form>
                            <form method="post" action="{{ route('battle-submission-replacements.reject', [$battle, $replacementRequest], absolute: false) }}" data-submit="reload">
                                @csrf
                                <button class="button button-quiet" type="submit">Decline</button>
                            </form>
                        </div>
                        @else
                        <form method="post" action="{{ route('battle-submission-replacements.reject', [$battle, $replacementRequest], absolute: false) }}" data-submit="reload">
                            @csrf
                            <button class="button button-quiet" type="submit">Decline</button>
                        </form>
                    @endif
                </div>
            @endif
        </section>
    @endif

    <div class="faceoff-rounds">
        @foreach ([1, 2] as $round)
            <section class="faceoff-round" aria-labelledby="round-{{ $round }}-title">
                <h2 id="round-{{ $round }}-title">Round {{ $round }}</h2>
                <div class="round-takes">
                    @foreach ($names as $guitaristId => $handle)
                        @php
                            $number = ($round - 1) * 2 + $loop->iteration;
                            $take = $data['submissions']->get($number - 1);
                            $isNextTake = $next && $next['round'] === $round && $next['guitarist_id'] === $guitaristId;
                        @endphp
                        <article @class(['take', 'take-next' => $isNextTake])>
                            <div class="take-description">
                                <h3>{{ $handle }}</h3>
                                <p class="take-number">Take {{ $number }}</p>
                                @if ($isNextTake)
                                    <p class="take-turn">Up next</p>
                                @elseif ($take)
                                    <p class="take-status">{{ number_format($take['play_count']) }} {{ Str::plural('play', $take['play_count']) }}</p>
                                @else
                                    <p class="take-status">Awaiting take</p>
                                @endif
                            </div>
                            @if ($take)
                                @if ($take['copyright_blocked'] ?? false)
                                    <p class="copyright-restriction" role="status">This audio is unavailable due to a copyright restriction.</p>
                                @else
                                    <div class="take-controls">
                                        <audio id="take-audio-{{ $number }}" preload="none" src="{{ $take['audio_url'] }}" data-play-url="{{ $take['play_url'] }}"></audio>
                                        <button class="button button-secondary play" type="button" aria-label="Play take {{ $number }}" aria-controls="take-audio-{{ $number }}" data-play="{{ $number }}">Play</button>
                                        @if ($take['wav_url'])
                                            <a class="button button-quiet wav-download" href="{{ $take['wav_url'] }}" aria-label="Download WAV for take {{ $number }}">Download WAV</a>
                                        @endif
                                    </div>
                                    <p class="audio-error hint" role="status" hidden></p>
                                @endif
                                <x-copyright-report-link :href="route('copyright-reports.create', ['battle' => $battle->id], absolute: false)" />
                                @if (in_array($state, [\App\Models\Battle::IN_PROGRESS, \App\Models\Battle::VOTING], true) && $viewerId === $guitaristId && ! $replacementRequest && ! ($take['copyright_blocked'] ?? false))
                                    <details class="take-replacement-disclosure">
                                        <summary>Replace this take</summary>
                                        <form class="stack" method="post"
                                            action="{{ route('battle-submission-replacements.store', [$battle, $take['submission_id']], absolute: false) }}"
                                            enctype="multipart/form-data" data-submit="reload">
                                            @csrf
                                            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                                            <div class="field">
                                                <label for="replacement-audio-file-{{ $take['submission_id'] }}">New audio file</label>
                                                <input id="replacement-audio-file-{{ $take['submission_id'] }}" name="audio" type="file" accept="audio/*,.wav" required>
                                            </div>
                                            <p class="hint">Your opponent must approve it. Your current take stays until then.</p>
                                            <button class="button button-secondary" type="submit">Request replacement</button>
                                        </form>
                                    </details>
                                @endif
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</section>
