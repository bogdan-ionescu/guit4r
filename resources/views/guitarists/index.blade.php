@extends('layouts.guit4r')

@section('title', 'Members')

@section('content')
    <header class="directory-header members-directory-header">
        <h1>Members</h1>
        @if ($pendingCount > 0)
            <p class="pending-members-count"><strong>{{ number_format($pendingCount) }}</strong> {{ $pendingCount === 1 ? 'more guitarist' : 'more guitarists' }} waiting for an invitation</p>
        @endif
    </header>

    <ul class="member-list" aria-label="Members">
        @forelse ($members as $member)
            <li class="panel member-card">
                <a class="member-profile" href="{{ route('guitarists.show', $member->username, absolute: false) }}" title="{{ '@'.$member->username }}">
                    <x-player-avatar :guitarist="$member" />
                    <span class="member-name">
                        <strong>{{ '@'.$member->username }}</strong>
                        @if (! $member->accepts_challenges)
                            <span class="member-challenge-status">Not accepting challenges</span>
                        @endif
                    </span>
                </a>
                @if ($member->accepts_challenges && auth()->user()?->isActiveGuitarist() && auth()->id() !== $member->id)
                    <a class="button button-secondary" href="{{ route('battles.create', ['opponent' => $member->username], absolute: false) }}"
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
