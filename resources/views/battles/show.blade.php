@extends('layouts.guit4r')

@php
    $state = $data['status'];
    $viewerId = auth()->id();
    $battlePath = route('battles.show', $battle, absolute: false);
    $signIn = route('login', ['next' => $battlePath]);
    $title = $names[$battle->challenger_id].' vs '.$names[$battle->challenged_id];
    $next = $data['next_turn'];
@endphp

@section('title', $title)

@section('content')
    <header class="battle-header">
        <a class="back-link" href="{{ route('battles.index') }}">← All battles</a>
        <div class="battle-heading">
            <h1>{{ $title }}</h1>
            <span class="status status-{{ $state }}">{{ \App\Models\Battle::STATUS_LABELS[$state] }}</span>
        </div>
        <div class="battle-subhead">
            <div>
                @if ($next)
                    <p class="next-turn">Next turn: {{ $names[$next['guitarist_id']] }} · Round {{ $next['round'] }}</p>
                @elseif ($state === 'pending')
                    <p class="muted">Waiting for {{ $names[$battle->challenged_id] }} to accept.</p>
                @elseif ($state === 'declined')
                    <p class="muted">This challenge was declined.</p>
                @elseif ($state === 'voting')
                    <p class="muted">Closes <time datetime="{{ $battle->voting_ends_at->toIso8601String() }}">{{ $battle->voting_ends_at->utc()->format('M j, Y · H:i') }} UTC</time></p>
                @endif
            </div>
            @if (in_array($state, ['pending', 'in_progress', 'voting'], true))
                <a class="nav-link" href="{{ $battlePath }}">Refresh battle</a>
            @endif
        </div>
    </header>

    <div class="battle-grid">
        <section class="panel" aria-labelledby="takes-title">
            <div class="section-title">
                <h2 id="takes-title">Takes</h2>
                <span class="muted">{{ count($data['submissions']) }} / 4</span>
            </div>
            @forelse ($data['submissions'] as $take)
                <article class="take">
                    <div class="take-description">
                        <h3>Take {{ $loop->iteration }} <span>· Round {{ $take['round'] }}</span></h3>
                        <p>{{ $names[$take['guitarist_id']] }}</p>
                    </div>
                    <div class="take-controls">
                        <audio id="take-audio-{{ $loop->iteration }}" preload="none" src="{{ $take['audio_url'] }}"></audio>
                        <button class="button button-secondary play" type="button" aria-controls="take-audio-{{ $loop->iteration }}" data-play="{{ $loop->iteration }}">Play take {{ $loop->iteration }}</button>
                    </div>
                    <p class="audio-error hint" role="status" hidden></p>
                </article>
            @empty
                <p class="empty">The first take will appear here when it’s published.</p>
            @endforelse
        </section>


        <aside class="battle-side stack" aria-label="Battle actions and result">
            @if ($state === 'pending' && $viewerId === $battle->challenged_id)
                <section class="panel" aria-labelledby="respond-title">
                    <h2 id="respond-title">Respond to challenge</h2>
                    <form class="stack" method="post" action="{{ $battlePath }}/accept" data-submit="reload">
                        @csrf
                        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                        <div class="button-row">
                            <button class="button button-primary" type="submit">Accept challenge</button>
                            <button class="button button-secondary" type="submit" formaction="{{ $battlePath }}/decline">Decline</button>
                        </div>
                    </form>
                </section>
            @elseif ($next && $viewerId === $next['guitarist_id'])
                <section class="panel" aria-labelledby="upload-title">
                    <h2 id="upload-title">Upload your take</h2>
                    <form class="stack" method="post" action="{{ $battlePath }}/submissions" enctype="multipart/form-data" data-submit="reload">
                        @csrf
                        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                        <input type="hidden" name="round" value="{{ $next['round'] }}">
                        <div class="field">
                            <label for="audio">Audio file</label>
                            <input id="audio" name="audio" type="file" accept="audio/*,.wav" aria-describedby="audio-help" required>
                            <p id="audio-help" class="muted hint">Round {{ $next['round'] }}. Choose an audio file up to 20 MB.</p>
                        </div>
                        <button class="button button-primary" type="submit">Publish take</button>
                    </form>
                </section>
            @endif

            @if ($state === 'voting')
                <section class="panel" aria-labelledby="ballot-title">
                    <h2 id="ballot-title">Score this battle</h2>
                    @if ($hasVoted)
                        <p class="confirmation" role="status">Your ballot is recorded.</p>
                    @elseif ($canVote)
                        <p class="muted">Give both guitarists a score from 1 to 5 in each category.</p>
                        <form class="stack ballot" method="post" action="{{ $battlePath }}/votes" data-submit="ballot">
                            @csrf
                            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                            @foreach ($skills as $skill)
                                <fieldset>
                                    <legend>{{ ucfirst($skill) }}</legend>
                                    <div class="score-row">
                                        @foreach ($names as $id => $handle)
                                            <div class="field score-field">
                                                <label for="{{ $skill }}-{{ $id }}"><span class="sr-only">{{ ucfirst($skill) }} for </span>{{ $handle }}</label>
                                                <select id="{{ $skill }}-{{ $id }}" name="skills.{{ $skill }}.{{ $id }}" data-skill="{{ $skill }}" data-guitarist="{{ $id }}" required>
                                                    <option value="">Select</option>
                                                    @foreach (range(1, 5) as $score)
                                                        <option value="{{ $score }}">{{ $score }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endforeach
                            <button class="button button-primary" type="submit">Submit ballot</button>
                        </form>
                    @elseif (! auth()->check())
                        <a class="button button-primary" href="{{ $signIn }}">Sign in to vote</a>
                    @elseif ($battle->hasParticipant($viewerId))
                        <p class="muted">Spectators score this battle.</p>
                    @endif
                </section>
            @elseif ($data['result'])
                <section class="panel result" aria-labelledby="result-title">
                    <h2 id="result-title">Battle result</h2>
                    <p class="result-outcome">{{ match ($data['result']['outcome']) {
                        'winner' => $names[$data['result']['winner_id']].' wins',
                        'draw' => 'Draw',
                        default => 'No votes',
                    } }}</p>
                    <ul class="result-totals">
                        @foreach ($data['result']['totals'] as $id => $total)
                            <li>{{ $names[$id] }}: {{ $total }} {{ $total === 1 ? 'point' : 'points' }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="panel matchup" aria-labelledby="players-title">
                <h2 id="players-title">Guitarists</h2>
                <dl>
                    @foreach (['challenger' => 'Challenger', 'challenged' => 'Opponent'] as $role => $label)
                        @php($participant = $data['participants'][$role])
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>
                                @if ($participant['profile_url'])
                                    <a href="{{ $participant['profile_url'] }}">{{ '@'.$participant['username'] }}</a>
                                @else
                                    {{ '@'.$participant['username'] }}
                                @endif
                            </dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        </aside>

        <section class="panel discussion-panel" aria-labelledby="comments-title">
            <div class="section-title">
                <h2 id="comments-title">Discussion</h2>
                <span class="muted">{{ $comments->count() }}</span>
            </div>
            <ol class="comments">
                @forelse ($comments as $comment)
                    <li>
                        <strong>{{ '@'.$comment->author->username }}</strong>
                        <p>{{ $comment->body }}</p>
                    </li>
                @empty
                    <li class="empty">No comments yet.</li>
                @endforelse
            </ol>
            @if (filled(auth()->user()?->username))
                <form class="stack comment-form" method="post" action="{{ $battlePath }}/comments" data-submit="reload">
                    @csrf
                    <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                    <div class="field">
                        <label for="comment">Comment</label>
                        <textarea id="comment" name="body" rows="3" maxlength="2000" required></textarea>
                    </div>
                    <button class="button button-secondary" type="submit">Post comment</button>
                </form>
            @elseif (! auth()->check())
                <a class="button button-secondary" href="{{ $signIn }}">Sign in to comment</a>
            @endif
        </section>
    </div>
@endsection
