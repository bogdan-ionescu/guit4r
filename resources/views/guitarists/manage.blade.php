@extends('layouts.guit4r')

@section('title', 'Manage profile')

@section('content')
    <div class="profile-management">
        <header class="section-header directory-header">
            <a class="back-link" href="{{ route('guitarists.show', $guitarist->username) }}">← Back to profile</a>
            <div class="profile-heading">
                <x-player-avatar :guitarist="$guitarist" />
                <h1>Manage profile</h1>
            </div>
        </header>

        <nav class="filters" aria-label="Profile settings">
            @foreach ($sections as $value => $label)
                <a class="button {{ $section === $value ? 'button-primary' : 'button-secondary' }}"
                    href="{{ route('guitarists.manage', ['guitarist' => $guitarist->username, 'section' => $value]) }}"
                    @if ($section === $value) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        <div class="stack">
            @switch($section)
                @case('photo')
                    @include('guitarists.partials.edit-photo')
                    @break
                @case('recordings')
                    @include('guitarists.partials.upload-recording')
                    @include('guitarists.partials.recordings', ['managing' => true])
                    @break
                @case('invitations')
                    @include('guitarists.partials.invitations')
                    @break
                @case('password')
                    @include('guitarists.partials.password')
                    @break
                @case('notifications')
                    @include('guitarists.partials.notification-preferences')
                    @break
                @default
                    @include('guitarists.partials.edit-profile')
            @endswitch
        </div>
    </div>
@endsection
