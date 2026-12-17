@extends('layouts.guit4r')

@section('title', 'Battles')

@section('content')
    @php
        $opponent = request()->query('opponent');
        $challengeOpen = is_string($opponent) && filled($opponent) && auth()->user()?->isActiveGuitarist();
    @endphp
    @if (auth()->user()?->isActiveGuitarist())
        <section class="panel my-battles" aria-labelledby="my-battles-title">
            <header class="my-battles-heading">
                <h2 id="my-battles-title">My Battles</h2>
                @if ($myBattleTasks->isNotEmpty())
                    <span class="notifications-count" aria-label="{{ $myBattleTasks->count() }} actions pending">{{ $myBattleTasks->count() }}</span>
                @endif
            </header>
            @if ($myBattleTasks->isNotEmpty())
                <ul class="my-battle-task-list">
                    @foreach ($myBattleTasks as $task)
                        @php
                            $myBattle = $task['battle'];
                            $myBattleStatus = $myBattle->statusAt($time);
                        @endphp
                        <li>
                            <a class="my-battle-task" href="{{ route('battles.show', $myBattle) }}">
                                <span class="status status-{{ $myBattleStatus }}">{{ $statuses[$myBattleStatus] }}</span>
                                <span class="my-battle-matchup">{{ '@'.$myBattle->challenger->username }} <span>vs</span> {{ '@'.$myBattle->challenged->username }}</span>
                                <span class="my-battle-action">{{ $task['action'] }} <span aria-hidden="true">→</span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <div class="my-battles-empty">
                    <div>
                        <h3>The crowd is waiting.</h3>
                        @if ($myActiveBattleCount > 0)
                            <p>You have {{ $myActiveBattleCount }} {{ Str::plural('battle', $myActiveBattleCount) }} in play or awaiting a reply. There’s always room to make history again. Pick a guitarist and give the community a performance they’ll remember forever.</p>
                        @else
                            <p>The stage is clear. Pick a guitarist and give the community a performance they’ll remember forever.</p>
                        @endif
                    </div>
                    <a class="button button-primary" href="{{ route('guitarists.index') }}">Browse guitarists</a>
                </div>
            @endif
        </section>
    @endif
    @if ($featured && ! $challengeOpen)
        @php
            $state = $featured->statusAt($time);
            $featuredUrl = route('battles.show', $featured);
        @endphp
        <section class="featured-battle" aria-label="Featured battle: {{ $statuses[$state] }}">
            <x-battle-backdrops :challenger="$featured->challenger" :opponent="$featured->challenged" />
            <span class="status status-{{ $state }} featured-battle-status" id="featured-battle-status">{{ $statuses[$state] }}</span>
            <a class="featured-matchup" href="{{ $featuredUrl }}"
                aria-label="{{ '@'.$featured->challenger->username.' vs @'.$featured->challenged->username }}"
                aria-describedby="featured-battle-status">
                <x-battle-matchup :challenger="$featured->challenger" :opponent="$featured->challenged" :featured="true" />
            </a>
            <p class="featured-battle-stats">
                <span>{{ $featured->submissions_count }}/4 takes</span> ·
                <span>{{ $featured->comments_count }} {{ Str::plural('comment', $featured->comments_count) }}</span> ·
                <span>{{ number_format($featured->view_count) }} {{ Str::plural('view', $featured->view_count) }}</span>
            </p>
            <div class="featured-battle-actions">
                @guest
                    <a class="button button-primary" href="{{ route('signup') }}">Create your profile</a>
                @endguest
                <a class="button button-quiet featured-listen" href="{{ $featuredUrl }}">
                    @if ($featured->submissions_count)
                        <span class="featured-play" aria-hidden="true"></span>
                    @endif
                    {{ $featured->submissions_count ? 'Listen to the battle' : 'View the battle' }}
                </a>
            </div>
            @guest
                <p class="hint">A member invite or challenge unlocks battles.</p>
            @endguest
        </section>
    @endif

    @php
        $listTitle = match ($status) {
            '' => 'All battles',
            \App\Models\Battle::IN_PROGRESS => 'Battles in progress',
            \App\Models\Battle::VOTING => 'Battles open for voting',
            \App\Models\Battle::CONCLUDED => 'Completed battles',
            default => $statuses[$status].' battles',
        };
    @endphp
    <section class="battle-directory" aria-label="Battle directory">
        <header @class(['battle-directory-header', 'battle-directory-header-filtered' => $status !== ''])>
            <h1>{{ $listTitle }}</h1>
            @include('battles.partials.filters', ['filterClass' => 'desktop-battle-filters'])
            <details class="mobile-battle-filters">
                <summary>{{ $status === '' ? 'All statuses' : $statuses[$status] }}</summary>
                @include('battles.partials.filters', ['filterClass' => 'mobile-battle-filter-options'])
            </details>
            @if (auth()->user()?->isActiveGuitarist())
                <button class="button button-primary" type="button" aria-expanded="{{ $challengeOpen ? 'true' : 'false' }}" aria-controls="challenge-panel" data-challenge-toggle>
                    Challenge a guitarist
                </button>
            @endif
        </header>

        @if (auth()->user()?->isActiveGuitarist())
            <section class="panel challenge-panel" id="challenge-panel" aria-label="Challenge a guitarist" @if (! $challengeOpen) hidden @endif>
                <div class="challenge-forms">
                    <form method="post" action="{{ url('/battles') }}" class="stack" aria-label="Challenge by username" data-submit="challenge">
                        @csrf
                        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                        <div class="field">
                            <label for="opponent-username">Opponent username</label>
                            <input id="opponent-username" name="opponent_username" autocapitalize="none" spellcheck="false" maxlength="32"
                                value="{{ $challengeOpen ? $opponent : '' }}" placeholder="e.g. stringpilot" required>
                        </div>
                        <button class="button button-primary" type="submit">Send challenge</button>
                    </form>
                    <form method="post" action="{{ url('/battles') }}" class="stack" aria-label="Challenge by email" data-submit="challenge">
                        @csrf
                        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                        <div class="field">
                            <label for="opponent-email">Opponent email</label>
                            <input id="opponent-email" name="opponent_email" type="email" maxlength="255" required>
                        </div>
                        <button class="button button-secondary" type="submit">Challenge by email</button>
                        <x-share-link />
                    </form>
                </div>
            </section>
        @endif

        <ul class="battle-list" aria-label="{{ $listTitle }}">
            @forelse ($battles as $battle)
                @php
                    $state = $battle->statusAt($time);
                    $voteCount = in_array($state, [\App\Models\Battle::VOTING, \App\Models\Battle::CONCLUDED], true) ? $battle->ballots_count : null;
                @endphp
                <li>
                    <a class="panel battle-list-item" href="{{ route('battles.show', $battle) }}"
                        aria-label="{{ '@'.$battle->challenger->username.' vs @'.$battle->challenged->username }}"
                        aria-describedby="battle-{{ $battle->id }}-status battle-{{ $battle->id }}-stats">
                        <span class="status status-{{ $state }}" id="battle-{{ $battle->id }}-status">{{ $statuses[$state] }}</span>
                        <x-battle-matchup :challenger="$battle->challenger" :opponent="$battle->challenged" />
                        <span class="battle-stats muted" id="battle-{{ $battle->id }}-stats">
                            <span>{{ $battle->submissions_count }}/4 takes</span>
                            · <span>{{ $battle->comments_count }} {{ Str::plural('comment', $battle->comments_count) }}</span>
                            · <span>{{ $voteCount ?? '—' }} {{ Str::plural('vote', $voteCount ?? 0) }}</span>
                        </span>
                    </a>
                </li>
            @empty
                <li class="panel battle-directory-empty">
                    <p>{{ $status === '' ? 'No battles yet.' : 'No '.Str::lower($listTitle).' right now.' }}</p>
                    @if ($status !== '')
                        <a class="button button-secondary" href="{{ route('battles.index') }}">View all battles</a>
                    @endif
                </li>
            @endforelse
        </ul>
        @if ($battles->hasPages())
            <nav aria-label="Battle pages" class="pagination">
                @if ($battles->previousPageUrl()) <a class="button button-secondary" href="{{ $battles->previousPageUrl() }}">Previous</a> @endif
                <span>Page {{ $battles->currentPage() }} of {{ $battles->lastPage() }}</span>
                @if ($battles->nextPageUrl()) <a class="button button-secondary" href="{{ $battles->nextPageUrl() }}">Next</a> @endif
            </nav>
        @endif
    </section>
@endsection
