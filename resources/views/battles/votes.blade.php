@extends('layouts.guit4r')

@php($matchup = implode(' vs ', $names))

@section('title', 'Votes · '.$matchup)

@section('content')
    <header class="votes-header">
        <a class="back-link" href="{{ route('battles.show', $battle, absolute: false) }}">Back to battle</a>
        <h1 class="votes-matchup" aria-label="{{ $matchup }}">
            <span class="votes-player">
                <span aria-hidden="true"><x-player-avatar :guitarist="$battle->challenger" /></span>
                <x-guitarist-handle :username="$battle->challenger->username" />
            </span>
            <span class="votes-versus">VS</span>
            <span class="votes-player">
                <span aria-hidden="true"><x-player-avatar :guitarist="$battle->challenged" /></span>
                <x-guitarist-handle :username="$battle->challenged->username" />
            </span>
        </h1>
    </header>

    @include('battles.partials.scorecards')
@endsection
