@extends('layouts.guit4r')

@section('title', 'GUIT4R')

@section('content')
    @if ($featured)
        @include('battles.partials.featured-battle')
    @else
        <section class="featured-battle home-no-featured" aria-labelledby="home-title">
            <h1 id="home-title">No battles are ready to feature right now.</h1>
            <a class="button button-secondary" href="{{ route('battles.index') }}">Browse battles</a>
        </section>
    @endif

    @if ($recentBattles->isNotEmpty())
        <section class="home-activity" aria-labelledby="home-activity-title">
            <header class="home-activity-heading">
                <h2 id="home-activity-title">Recently updated</h2>
                <a class="button button-secondary" href="{{ route('battles.index', ['status' => 'all']) }}">View all battles</a>
            </header>
            <ul class="battle-list" aria-label="Battles by latest activity">
                @foreach ($recentBattles as $battle)
                    @include('battles.partials.list-item', ['battle' => $battle])
                @endforeach
            </ul>
        </section>
    @endif
@endsection
