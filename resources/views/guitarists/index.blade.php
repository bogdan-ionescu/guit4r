@extends('layouts.guit4r')

@section('title', 'Members')

@section('content')
    <header class="directory-header">
        <h1>Members</h1>
    </header>

    <ul class="member-list" aria-label="Members">
        @forelse ($members as $member)
            <li class="panel member-card">
                <a class="member-profile" href="{{ route('guitarists.show', $member->username, absolute: false) }}">
                    <x-player-avatar :guitarist="$member" />
                    <strong>{{ '@'.$member->username }}</strong>
                </a>
                @if (! $member->accepts_challenges)
                    <span class="hint">Not accepting challenges</span>
                @elseif (auth()->user()?->isActiveGuitarist() && auth()->id() !== $member->id)
                    <a class="button button-secondary" href="{{ route('battles.index', ['opponent' => $member->username], absolute: false) }}"
                        aria-label="Challenge {{ '@'.$member->username }}">Challenge</a>
                @endif
            </li>
        @empty
            <li class="empty">No members yet.</li>
        @endforelse
    </ul>

    @if ($members->hasPages())
        <nav class="pagination" aria-label="Member pages">
            @if ($members->previousPageUrl()) <a class="button button-secondary" href="{{ $members->previousPageUrl() }}">Previous</a> @endif
            @if ($members->nextPageUrl()) <a class="button button-secondary" href="{{ $members->nextPageUrl() }}">Next</a> @endif
        </nav>
    @endif
@endsection
