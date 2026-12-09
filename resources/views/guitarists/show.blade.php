@extends('layouts.guit4r')

@section('title', '@'.$profile['username'])

@section('content')
    <header class="section-header directory-header public-profile-header">
        <div class="profile-identity">
            <div class="profile-heading">
                <x-player-avatar :guitarist="$guitarist" />
                <h1>{{ '@'.$profile['username'] }}</h1>
            </div>
            @can('manage', $guitarist)
                <a class="button button-secondary" href="{{ route('guitarists.manage', $guitarist->username) }}">Manage profile</a>
            @else
                @if (! $guitarist->accepts_challenges)
                    <span class="hint">Not accepting challenges</span>
                @elseif (filled(auth()->user()?->username))
                    <a class="button button-primary" href="{{ route('battles.index', ['opponent' => $guitarist->username], absolute: false) }}">Challenge</a>
                @endif
            @endcan
        </div>
        @if (filled($profile['location']) || filled($profile['external_url']))
            <div class="profile-public-details">
                @if (filled($profile['location']))
                    <span class="muted">{{ $profile['location'] }}</span>
                @endif
                @if (filled($profile['external_url']))
                    <a href="{{ $profile['external_url'] }}">{{ $profile['external_url'] }}</a>
                @endif
            </div>
        @endif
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
