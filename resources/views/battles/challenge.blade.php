@extends('layouts.guit4r')

@section('title', 'Challenge a guitarist')

@section('content')
    <header class="section-header challenge-page-header">
        <a class="back-link" href="{{ route('battles.index', absolute: false) }}">← Battles</a>
        <h1>Challenge a guitarist</h1>
        <p>Choose a member by username, or invite a guitarist by email to join you on stage.</p>
    </header>

    <section class="panel challenge-panel" aria-label="Challenge a guitarist">
        <div class="challenge-forms">
            <form method="post" action="{{ url('/battles') }}" class="stack" aria-label="Challenge by username" data-submit="challenge">
                @csrf
                <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                <div class="field">
                    <label for="opponent-username">Guitarist username</label>
                    <div class="opponent-picker" data-opponent-picker data-search-url="{{ route('battles.opponents', absolute: false) }}">
                        <input id="opponent-username" type="search" role="combobox" aria-autocomplete="list" aria-expanded="false"
                            aria-controls="opponent-options" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="32"
                            value="{{ $selectedOpponent?->username }}" placeholder="Search usernames" required data-opponent-search>
                        <input type="hidden" name="opponent_username" value="{{ $selectedOpponent?->username }}" data-opponent-value>
                        <ul class="opponent-options" id="opponent-options" role="listbox" hidden data-opponent-options></ul>
                        <p class="hint opponent-picker-status" aria-live="polite" data-opponent-status>
                            @if ($selectedOpponent)
                                Selected {{ '@'.$selectedOpponent->username }}
                            @else
                                Type a username and choose a guitarist from the results.
                            @endif
                        </p>
                    </div>
                </div>
                <button class="button button-primary" type="submit">Send challenge</button>
            </form>
            <form method="post" action="{{ url('/battles') }}" class="stack" aria-label="Challenge by email" data-submit="challenge">
                @csrf
                <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                <div class="field">
                    <label for="opponent-email">Guitarist email</label>
                    <input id="opponent-email" name="opponent_email" type="email" maxlength="255" placeholder="e.g. player@example.com" required>
                </div>
                <button class="button button-secondary" type="submit">Challenge by email</button>
                <x-share-link />
            </form>
        </div>
    </section>
@endsection
