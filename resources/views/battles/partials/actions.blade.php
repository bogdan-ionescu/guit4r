@if ($state === 'pending' && $viewerId === $battle->challenged_id)
    <section class="panel battle-action-panel" aria-labelledby="respond-title">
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
@endif

@if ($state === 'voting')
    <section @class(['panel', 'battle-action-panel', 'ballot-sign-in' => ! auth()->check()]) aria-labelledby="ballot-title">
        <h2 id="ballot-title">Score this battle</h2>
        @if ($hasVoted)
            <p class="confirmation" role="status">Your ballot is recorded.</p>
        @elseif ($canVote)
            <p class="muted">Give both guitarists a score from 1 to 5 in each category.</p>
            <p class="ballot-disclosure" id="ballot-disclosure">Your handle and scores will be public after voting closes.</p>
            <form class="stack ballot" method="post" action="{{ $battlePath }}/votes" data-submit="ballot" aria-describedby="ballot-disclosure">
                @csrf
                <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                @foreach ($skills as $skill => $description)
                    <fieldset>
                        <legend>{{ ucfirst($skill) }}</legend>
                        <p class="ballot-category-description">{{ $description }}</p>
                        <div class="score-row">
                            @foreach ($names as $id => $handle)
                                <div class="field score-field">
                                    <label class="sr-only" for="{{ $skill }}-{{ $id }}">{{ ucfirst($skill) }} for {{ $handle }}</label>
                                    <x-guitarist-handle :username="$handle" />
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
                <button class="button button-secondary" type="submit">Submit ballot</button>
            </form>
        @elseif (! auth()->check())
            <a class="button button-secondary" href="{{ $signIn }}">Sign in to vote</a>
        @elseif (auth()->user()?->membership_pending)
            <p class="muted">You can vote after a member invites you.</p>
        @elseif ($battle->hasParticipant($viewerId))
            <p class="muted">Spectators score this battle.</p>
        @endif
    </section>
@endif
