@extends('layouts.guit4r')

@section('title', '@'.$profile['username'])

@section('content')
    <header class="section-header directory-header public-profile-header">
        <div class="profile-identity">
            <div class="profile-heading">
                <x-player-avatar :guitarist="$guitarist" />
                <div class="profile-name">
                    <h1>{{ '@'.$profile['username'] }}</h1>
                    @if (! $guitarist->accepts_challenges)
                        <span class="profile-challenge-status">Not accepting challenges</span>
                    @endif
                </div>
            </div>
            @can('manage', $guitarist)
                <a class="button button-secondary" href="{{ route('guitarists.manage', $guitarist->username) }}">Manage profile</a>
            @else
                <div class="button-row profile-actions">
                    @if (auth()->user()?->isActiveGuitarist() && $guitarist->membership_pending)
                        <form method="post" action="{{ route('guitarists.invite', $guitarist->username) }}" data-submit="reload">
                            @csrf
                            <button class="button button-primary" type="submit">Invite</button>
                            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                        </form>
                    @endif
                    @if ($guitarist->accepts_challenges && auth()->user()?->isActiveGuitarist())
                        <a @class(['button', 'button-secondary' => $guitarist->membership_pending, 'button-primary' => ! $guitarist->membership_pending])
                            href="{{ route('battles.index', ['opponent' => $guitarist->username], absolute: false) }}">Challenge</a>
                    @endif
                </div>
            @endcan
        </div>
        @if ($guitarist->membership_pending)
            @can('manage', $guitarist)
                <p class="profile-membership"><strong>Membership pending.</strong> Share your profile link with a GUIT4R member. Once they invite or challenge you, you can start challenges and vote on battles.</p>
            @else
                <p class="profile-membership">
                    <strong>Membership pending.</strong>
                    @if (auth()->user()?->isActiveGuitarist())
                        {{ $guitarist->accepts_challenges ? 'Invite or challenge this guitarist to activate their membership.' : 'Invite this guitarist to activate their membership.' }}
                    @else
                        This guitarist is waiting for an invitation.
                    @endif
                </p>
            @endcan
        @endif
        <div class="profile-public-details">
            @if (filled($profile['location']))
                <span class="muted">{{ $profile['location'] }}</span>
            @endif
            @if (filled($profile['external_url']))
                <a href="{{ $profile['external_url'] }}">{{ $profile['external_url'] }}</a>
            @endif
            <span class="muted">{{ number_format($profile['visit_count']) }} profile {{ Str::plural('view', $profile['visit_count']) }}</span>
        </div>
        @if (filled($profile['bio']))
            <p class="profile-copy profile-bio">{{ $profile['bio'] }}</p>
        @endif
        @include('guitarists.partials.attribution', ['compact' => true])
    </header>
    <div class="stack">
        <section class="panel" aria-labelledby="profile-battles-title">
            <h2 id="profile-battles-title">Battles</h2>
            <ul class="profile-list profile-battle-list">
                @forelse ($profile['battles'] as $battle)
                    @php
                        $status = $battle['status'];
                        $result = $battle['result'];
                    @endphp
                    <li class="profile-battle-link">
                        <a class="battle-card-target" href="{{ $battle['url'] }}"
                            aria-label="{{ collect($battle['players'])->map(fn ($player) => '@'.$player->username)->implode(' vs ') }}"></a>
                        <span class="profile-battle-meta">
                            <span class="status status-{{ $status }}">{{ $result ? 'Completed' : \App\Models\Battle::STATUS_LABELS[$status] }}</span>
                            @if (in_array($result['outcome'] ?? null, ['draw', 'no_votes'], true))
                                <span class="muted hint">{{ $result['outcome'] === 'draw' ? 'Draw' : 'No votes' }}</span>
                            @endif
                            <span class="profile-battle-arrow" aria-hidden="true">→</span>
                        </span>
                        <span class="profile-battle-matchup">
                            @foreach ($battle['players'] as $player)
                                @unless ($loop->first)
                                    <span class="profile-battle-versus">VS</span>
                                @endunless
                                <span class="profile-battle-player">
                                    <x-player-avatar :guitarist="$player" />
                                    <strong><x-guitarist-handle :username="$player->username" /></strong>
                                    @if ($result && $result['outcome'] !== 'no_votes')
                                        <span class="profile-battle-score">
                                            <strong>{{ $result['totals'][$player->id] }}</strong> pts
                                            @if ($result['winner_id'] === $player->id)
                                                <span class="winner-mark">Winner</span>
                                            @endif
                                        </span>
                                    @endif
                                </span>
                            @endforeach
                        </span>
                    </li>
                @empty
                    <li class="empty">No accepted battles yet.</li>
                @endforelse
            </ul>
        </section>
        @include('guitarists.partials.recordings')
    </div>
@endsection
