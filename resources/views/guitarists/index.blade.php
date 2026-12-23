@extends('layouts.guit4r')

@section('title', 'Members')

@section('content')
    <header class="directory-header members-directory-header">
        <h1>Members</h1>
        @if ($pendingCount > 0)
            <p class="pending-members-count"><strong>{{ number_format($pendingCount) }}</strong> {{ $pendingCount === 1 ? 'more guitarist' : 'more guitarists' }} waiting for an invitation</p>
        @endif
    </header>

    <div class="members-table-scroll" role="region" aria-label="Member scores table" tabindex="0">
    <table class="members-table">
        <thead>
            <tr>
                @foreach ($sorts as $value => $label)
                    @php
                        $nextDirection = $sort === $value
                            ? ($direction === 'asc' ? 'desc' : 'asc')
                            : ($value === 'username' ? 'asc' : 'desc');
                    @endphp
                    <th id="member-sort-{{ $value }}" scope="col" @class(['member-sort-active' => $sort === $value]) @if ($sort === $value) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                        <a href="{{ route('members.index', ['sort' => $value, 'direction' => $nextDirection], absolute: false) }}">
                            {{ $label }}
                            @if ($sort === $value)
                                <span aria-hidden="true">{{ $direction === 'asc' ? '↑' : '↓' }}</span>
                            @endif
                        </a>
                    </th>
                    @if ($value === 'username')
                        <th scope="col" aria-label="Challenge actions"></th>
                    @endif
                @endforeach
            </tr>
        </thead>
        <tbody>
        @forelse ($members as $member)
            <tr>
                <td headers="member-sort-rank" @class(['member-sort-active' => $sort === 'rank'])>
                    @if ($member->rating_metrics['rank'] === null)
                        <span class="member-metric-empty">Unranked</span>
                    @else
                        <strong>#{{ number_format($member->rating_metrics['rank']) }}</strong>
                    @endif
                </td>
                <th @class(['members-table-name' => true, 'member-sort-active' => $sort === 'username']) scope="row">
                    <span class="members-table-name-content">
                        <a class="member-profile" href="{{ route('guitarists.show', $member->username, absolute: false) }}" title="{{ '@'.$member->username }}">
                            <x-player-avatar :guitarist="$member" />
                            <span class="member-name">
                                <strong>{{ '@'.$member->username }}</strong>
                                @if (! $member->accepts_challenges)
                                    <span class="member-challenge-status">Not accepting challenges</span>
                                @endif
                            </span>
                        </a>
                    </span>
                </th>
                <td class="members-table-challenge-cell">
                    @if ($member->accepts_challenges && (auth()->guest() || (auth()->user()->isActiveGuitarist() && auth()->id() !== $member->id)))
                        @php
                            $challengeUrl = route('battles.create', ['opponent' => $member->username], absolute: false);
                            if (auth()->guest()) {
                                $challengeUrl = route('login', ['next' => $challengeUrl], absolute: false);
                            }
                        @endphp
                        <a class="button button-secondary members-table-challenge" href="{{ $challengeUrl }}"
                            aria-label="Challenge {{ '@'.$member->username }}">Challenge</a>
                    @endif
                </td>
                @foreach ($sorts as $key => $label)
                    @if (! in_array($key, ['rank', 'username'], true))
                        @php
                            $metric = in_array($key, ['battle_responsiveness', 'voting_participation'], true)
                                ? $member->directory_metrics[$key]
                                : null;
                            $rating = $key === 'overall_rating'
                                ? $member->rating_metrics['overall']
                                : ($member->rating_metrics['skills'][str_replace('_rating', '', $key)] ?? null);
                        @endphp
                        <td headers="member-sort-{{ $key }}" @class(['member-sort-active' => $sort === $key])>
                        @if ($key === 'last_seen')
                            @if ($member->last_seen_at === null)
                                <span class="member-metric-empty">Not recorded</span>
                            @else
                                @php
                                    $lastSeenSeconds = (int) $member->last_seen_at->diffInSeconds(now());
                                    $lastSeenLabel = match (true) {
                                        $lastSeenSeconds < 60 => 'Just now',
                                        $lastSeenSeconds < 3600 => floor($lastSeenSeconds / 60).'m ago',
                                        $lastSeenSeconds < 86400 => floor($lastSeenSeconds / 3600).'h ago',
                                        $lastSeenSeconds < 604800 => floor($lastSeenSeconds / 86400).'d ago',
                                        default => $member->last_seen_at->format('M j, Y'),
                                    };
                                @endphp
                                <time datetime="{{ $member->last_seen_at->toISOString() }}" title="{{ $member->last_seen_at->toDayDateTimeString() }}">{{ $lastSeenLabel }}</time>
                            @endif
                        @elseif ($key === 'battle_responsiveness' || $key === 'voting_participation')
                            @if ($metric['percentage'] === null)
                                <span class="member-metric-empty">No record</span>
                            @else
                                <strong>{{ $metric['percentage'] }}%</strong>
                                <span class="member-metric-detail">{{ $metric['completed'] }}/{{ $metric['total'] }}</span>
                                <span class="member-score-meter" aria-hidden="true" style="--score: {{ $metric['percentage'] }}%"><span></span></span>
                            @endif
                        @elseif ($key === 'recruits')
                            <strong class="members-table-recruit-count">{{ number_format($member->recruits_count) }}</strong>
                        @elseif ($key === 'backing_tracks')
                            <strong class="members-table-recruit-count">{{ number_format($member->backing_track_count) }}</strong>
                        @else
                            @if ($rating === null)
                                <span class="member-metric-empty">—</span>
                            @else
                                <strong>{{ number_format($rating, 2) }}</strong><span class="member-metric-detail">/5</span>
                            @endif
                        @endif
                        </td>
                    @endif
                @endforeach
            </tr>
        @empty
            <tr><td class="empty" colspan="{{ count($sorts) + 1 }}">No members yet.</td></tr>
        @endforelse
        </tbody>
    </table>
    </div>

    @if ($members->hasPages())
        <nav class="pagination" aria-label="Member pages">
            @if ($members->previousPageUrl()) <a class="button button-secondary" href="{{ $members->previousPageUrl() }}">Previous</a> @endif
            @if ($members->nextPageUrl()) <a class="button button-secondary" href="{{ $members->nextPageUrl() }}">Next</a> @endif
        </nav>
    @endif
@endsection
