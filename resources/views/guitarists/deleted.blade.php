@extends('layouts.guit4r')

@section('title', '@'.$profile['username'].' · Deleted')

@section('content')
    <header class="section-header directory-header">
        <h1>{{ '@'.$profile['username'] }}</h1>
        <p>Deleted</p>
    </header>

    @include('guitarists.partials.attribution')
@endsection
