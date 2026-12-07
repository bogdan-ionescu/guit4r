@extends('layouts.guit4r')

@php($matchup = implode(' vs ', $names))

@section('title', 'Votes · '.$matchup)

@section('content')
    <header class="section-header directory-header">
        <a class="back-link" href="{{ route('battles.show', $battle, absolute: false) }}">Back to battle</a>
        <h1>{{ $matchup }}</h1>
    </header>

    @include('battles.partials.scorecards')
@endsection
