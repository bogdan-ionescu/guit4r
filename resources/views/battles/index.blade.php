@extends('layouts.guit4r')

@section('title', 'Battles')

@section('content')
    @if (auth()->user()?->isActiveGuitarist())
        <section @class(['panel', 'my-battles', 'my-battles-empty-state' => $myBattleTasks->isEmpty()]) aria-labelledby="my-battles-title">
            <header class="my-battles-heading">
                <h2 id="my-battles-title">My Battles</h2>
                @if ($myBattleTasks->isNotEmpty())
                    <span class="notifications-count" aria-label="{{ $myBattleTasks->count() }} actions pending">{{ $myBattleTasks->count() }}</span>
                @endif
                <a class="my-battles-view-link" href="{{ route('battles.index', ['status' => 'all', 'mine' => 1], absolute: false) }}">View my battles <span aria-hidden="true">→</span></a>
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
                    <a class="button button-secondary" href="{{ route('members.index') }}">Find your rival</a>
                </div>
            @endif
        </section>
    @endif
    @php
        $listTitle = match ($status) {
            'all' => 'All battles',
            \App\Models\Battle::IN_PROGRESS => 'Battles in progress',
            \App\Models\Battle::VOTING => 'Battles open for voting',
            \App\Models\Battle::CONCLUDED => 'Completed battles',
            default => $statuses[$status].' battles',
        };
    @endphp
    @if ($featured)
        @include('battles.partials.featured-battle')
    @endif
    <section class="battle-directory" aria-label="Battle directory">
        <header @class(['battle-directory-header', 'battle-directory-header-filtered' => $status !== ''])>
            <h1>{{ $listTitle }}</h1>
            @include('battles.partials.filters', ['filterClass' => 'desktop-battle-filters'])
            <div class="mobile-battle-filter-row">
                @if ($canFilterMine)
                    @include('battles.partials.my-filter-toggle')
                @endif
                <details class="mobile-battle-filters">
                    <summary>{{ $status === 'all' ? 'All statuses' : $statuses[$status] }}</summary>
                    @include('battles.partials.filters', ['filterClass' => 'mobile-battle-filter-options', 'canFilterMine' => false])
                </details>
            </div>
        </header>

        <ul class="battle-list" aria-label="{{ $listTitle }}">
            @forelse ($battles as $battle)
                @include('battles.partials.list-item', ['battle' => $battle])
            @empty
                <li class="panel battle-directory-empty">
                    <p>{{ $mine ? 'No battles match these filters.' : ($status === 'all' ? 'No battles yet.' : 'No '.Str::lower($listTitle).' right now.') }}</p>
                    @if ($status !== 'all')
                        <a class="button button-secondary" href="{{ route('battles.index', ['status' => 'all'] + ($mine ? ['mine' => 1] : [])) }}">View all battles</a>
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
