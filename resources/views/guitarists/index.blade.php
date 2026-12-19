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
                @endforeach
            </tr>
        </thead>
        <tbody>
        @forelse ($members as $member)
            <tr>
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
                        @if ($member->accepts_challenges && auth()->user()?->isActiveGuitarist() && auth()->id() !== $member->id)
                            <a class="button button-secondary members-table-challenge" href="{{ route('battles.create', ['opponent' => $member->username], absolute: false) }}"
                                aria-label="Challenge {{ '@'.$member->username }}">Challenge</a>
                        @endif
                    </span>
                </th>
                @foreach (['challenge_responsiveness', 'battle_responsiveness', 'voting_participation'] as $metricKey)
                    @php($metric = $member->directory_metrics[$metricKey])
                    <td headers="member-sort-{{ $metricKey }}" @class(['member-sort-active' => $sort === $metricKey])>
                        <span class="member-metric-label" aria-hidden="true">{{ $sorts[$metricKey] }}</span>
                        @if ($metric['percentage'] === null)
                            <span class="member-metric-empty">No record</span>
                        @else
                            <strong>{{ $metric['percentage'] }}%</strong>
                            <span class="member-metric-detail">{{ $metric['completed'] }}/{{ $metric['total'] }}</span>
                            <span class="member-score-meter" aria-hidden="true" style="--score: {{ $metric['percentage'] }}%"><span></span></span>
                        @endif
                    </td>
                @endforeach
                <td headers="member-sort-recruits" @class(['member-sort-active' => $sort === 'recruits'])>
                    <span class="member-metric-label" aria-hidden="true">Recruits</span>
                    <strong class="members-table-recruit-count">{{ number_format($member->recruits_count) }}</strong>
                </td>
            </tr>
        @empty
            <tr><td class="empty" colspan="5">No members yet.</td></tr>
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
