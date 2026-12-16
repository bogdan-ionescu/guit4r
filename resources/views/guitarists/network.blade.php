@extends('layouts.guit4r')

@section('title', ucfirst($direction).' · @'.$guitarist->username)

@section('content')
    <header class="profile-network-header">
        <div class="profile-network-heading">
            <h1><a class="profile-network-owner" href="{{ route('guitarists.show', $guitarist->username, absolute: false) }}">{{ '@'.$guitarist->username }}</a></h1>
        </div>
        <nav class="profile-network-tabs" aria-label="Profile connections">
            <a class="button {{ $direction === 'followers' ? 'button-primary' : 'button-secondary' }}" href="{{ route('guitarists.followers', $guitarist->username, absolute: false) }}">
                Followers <span>{{ number_format($followerCount) }}</span>
            </a>
            <a class="button {{ $direction === 'following' ? 'button-primary' : 'button-secondary' }}" href="{{ route('guitarists.following', $guitarist->username, absolute: false) }}">
                Following <span>{{ number_format($followingCount) }}</span>
            </a>
        </nav>
    </header>

    <ul class="member-list" aria-label="{{ ucfirst($direction) }}">
        @forelse ($members as $member)
            <li class="panel member-card">
                <a class="member-profile" href="{{ route('guitarists.show', $member->username, absolute: false) }}" title="{{ '@'.$member->username }}">
                    <x-player-avatar :guitarist="$member" />
                    <span class="member-name"><strong>{{ '@'.$member->username }}</strong></span>
                </a>
            </li>
        @empty
            <li class="empty">{{ $direction === 'followers' ? 'No followers yet.' : 'Not following anyone yet.' }}</li>
        @endforelse
    </ul>

    @if ($members->hasPages())
        <nav class="pagination" aria-label="{{ ucfirst($direction) }} pages">
            @if ($members->previousPageUrl()) <a class="button button-secondary" href="{{ $members->previousPageUrl() }}">Previous</a> @endif
            @if ($members->nextPageUrl()) <a class="button button-secondary" href="{{ $members->nextPageUrl() }}">Next</a> @endif
        </nav>
    @endif
@endsection
