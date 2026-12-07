@extends('layouts.guit4r')

@section('title', 'Battles')

@section('content')
    <div class="directory">
        <section>
            <header class="section-header directory-header">
                <h1>Guitar battles</h1>
                <p>Challenge a guitarist, trade two rounds of takes, and hear how the matchup plays out.</p>
            </header>

            <form method="get" action="{{ route('battles.index') }}" class="filters">
                <label for="battle-status">Status</label>
                <select id="battle-status" name="status">
                    <option value="">All battles</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="button button-secondary" type="submit">Filter</button>
            </form>

            <ul class="battle-list">
                @forelse ($battles as $battle)
                    @php($state = $battle->statusAt($time))
                    <li class="battle-list-item">
                        <a href="{{ route('battles.show', $battle) }}">{{ '@'.$battle->challenger->username }} vs {{ '@'.$battle->challenged->username }}</a>
                        <span class="status status-{{ $state }}">{{ $statuses[$state] }}</span>
                    </li>
                @empty
                    <li class="empty">No battles match this view.</li>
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

        <aside class="panel challenge-panel" aria-labelledby="challenge-title">
            <h2 id="challenge-title">Issue a challenge</h2>
            @if (filled(auth()->user()?->username))
                <form method="post" action="{{ url('/battles') }}" class="stack" data-submit="challenge">
                    @csrf
                    <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                    <div class="field">
                        <label for="opponent-username">Opponent username</label>
                        <input id="opponent-username" name="opponent_username" autocapitalize="none" spellcheck="false" maxlength="32" placeholder="e.g. stringpilot" required>
                    </div>
                    <button class="button button-primary" type="submit">Send challenge</button>
                </form>
            @else
                <p class="muted">Sign in with a guitarist profile to start a battle.</p>
                <a class="button button-primary" href="{{ route('login') }}">Sign in to challenge</a>
            @endif
        </aside>
    </div>
@endsection
