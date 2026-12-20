@extends('layouts.guit4r')

@section('title', '@'.$profile['username'])

@section('content')
    <header class="public-profile-header">
        <div class="profile-hero">
            <div class="profile-portrait"><x-player-avatar :guitarist="$guitarist" /></div>
            <div class="profile-summary">
                <div class="profile-name">
                    <h1>{{ '@'.$profile['username'] }}</h1>
                    @if (! $guitarist->accepts_challenges)
                        <span class="profile-challenge-status">Not accepting challenges</span>
                    @endif
                </div>
                @if (filled($profile['location']) || filled($profile['external_url']))
                    <div class="profile-public-details">
                        @if (filled($profile['location']))
                            <span class="profile-location">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z" />
                                    <circle cx="12" cy="10" r="2.5" />
                                </svg>
                                {{ $profile['location'] }}
                            </span>
                        @endif
                        @if (filled($profile['external_url']))
                            <a class="profile-external-link" href="{{ $profile['external_url'] }}" target="_blank" rel="noopener noreferrer">
                                {{ parse_url($profile['external_url'], PHP_URL_HOST) ?: $profile['external_url'] }} <span aria-hidden="true">↗</span>
                            </a>
                        @endif
                    </div>
                @endif
                @if (filled($profile['bio']))
                    <p class="profile-copy profile-bio">{{ $profile['bio'] }}</p>
                @endif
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
                <div class="profile-footnote">
                    @include('guitarists.partials.attribution', ['compact' => true])
                    <span>{{ number_format($profile['visit_count']) }} profile {{ Str::plural('view', $profile['visit_count']) }}</span>
                    <span class="profile-network-links">
                        <a href="{{ route('guitarists.followers', $guitarist->username, absolute: false) }}">{{ number_format($profile['follower_count']) }} {{ Str::plural('follower', $profile['follower_count']) }}</a>
                        <a href="{{ route('guitarists.following', $guitarist->username, absolute: false) }}">{{ number_format($profile['following_count']) }} following</a>
                    </span>
                </div>
                @can('manage', $guitarist)
                    <a class="button button-secondary profile-primary-action" href="{{ route('guitarists.manage', $guitarist->username) }}">Manage profile</a>
                @else
                    <div class="button-row profile-actions">
                        @if (auth()->id() !== $guitarist->id)
                            @if (auth()->user()?->isActiveGuitarist())
                                <form method="post" action="{{ route($profile['is_following'] ? 'guitarists.unfollow' : 'guitarists.follow', $guitarist->username) }}">
                                    @csrf
                                    @if ($profile['is_following']) @method('DELETE') @endif
                                    <button class="button button-secondary" type="submit">{{ $profile['is_following'] ? 'Following' : 'Follow' }}</button>
                                </form>
                            @elseif (auth()->check())
                                <span class="muted hint">An invitation unlocks following.</span>
                            @else
                                <a class="button button-secondary" href="{{ route('login', ['next' => request()->getPathInfo()]) }}">Sign in to follow</a>
                            @endif
                        @endif
                        @if (auth()->user()?->isActiveGuitarist() && $guitarist->membership_pending)
                            <form method="post" action="{{ route('guitarists.invite', $guitarist->username) }}" data-submit="reload">
                                @csrf
                                <button class="button button-secondary" type="submit">Invite</button>
                                <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                            </form>
                        @endif
                        @if ($guitarist->accepts_challenges && auth()->user()?->isActiveGuitarist())
                            <a class="button button-primary" href="{{ route('battles.create', ['opponent' => $guitarist->username], absolute: false) }}">Challenge</a>
                        @endif
                    </div>
                @endcan
            </div>
            @if (filled($profile['external_url']))
                <aside class="profile-link-panel panel" aria-label="External profile link">
                    <span class="profile-eyebrow">ONLINE</span>
                    <a href="{{ $profile['external_url'] }}" target="_blank" rel="noopener noreferrer">
                        {{ parse_url($profile['external_url'], PHP_URL_HOST) ?: $profile['external_url'] }} <span aria-hidden="true">↗</span>
                    </a>
                </aside>
            @endif
        </div>
    </header>
    <div class="stack">
        @php
            $ratingLabels = [
                'precision' => 'Precision',
                'rhythm' => 'Rhythm',
                'feel' => 'Feel',
                'phrasing' => 'Phrasing',
                'creativity' => 'Creativity',
            ];
            $participationMetrics = [
                ['key' => 'battle_responsiveness', 'label' => 'Battle response'],
                ['key' => 'voting_participation', 'label' => 'Voting participation'],
            ];
        @endphp
        <section class="profile-ratings" aria-label="GUIT4R Rank and performance ratings">
            <dl class="profile-rating-summary">
                <div><dt>GUIT4R Rank</dt><dd>{{ $profile['ratings']['rank'] === null ? 'Unranked' : '#'.number_format($profile['ratings']['rank']) }}</dd></div>
                <div><dt>Overall</dt><dd>{{ $profile['ratings']['overall'] === null ? '—' : number_format($profile['ratings']['overall'], 2).'/5' }}</dd></div>
            </dl>
            <dl class="profile-skill-ratings" aria-label="Skill ratings">
                @foreach ($ratingLabels as $skill => $label)
                    @php
                        $rating = $profile['ratings']['skills'][$skill] ?? null;
                    @endphp
                    <div class="profile-skill-rating">
                        <dt>{{ $label }}</dt>
                        <dd>
                            @if ($rating === null)
                                <span class="profile-skill-unrated">No rating</span>
                            @else
                                <span class="profile-star-rating" role="img" aria-label="{{ number_format($rating, 2) }} out of 5 stars">
                                    <span aria-hidden="true">★★★★★</span>
                                    <span class="profile-star-rating-fill" aria-hidden="true" style="--star-fill: {{ $rating / 5 * 100 }}%">★★★★★</span>
                                </span>
                                <strong>{{ number_format($rating, 2) }}<span>/5</span></strong>
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </section>
        <section class="profile-participation" aria-label="Participation">
            <div class="profile-participation-grid">
                @foreach ($participationMetrics as $item)
                    @php
                        $metric = $profile['participation'][$item['key']];
                    @endphp
                    <article class="profile-participation-metric">
                        <h3>{{ $item['label'] }}</h3>
                        <strong @class(['is-unrated' => $metric['percentage'] === null])>{{ $metric['percentage'] === null ? 'No score yet' : $metric['percentage'].'%' }}</strong>
                        <span @class(['profile-participation-meter', 'is-unrated' => $metric['percentage'] === null]) aria-hidden="true" style="--score: {{ $metric['percentage'] ?? 0 }}%"><span></span></span>
                    </article>
                @endforeach
            </div>
        </section>
        <section class="panel profile-battles-section" aria-labelledby="profile-battles-title">
            <h2 id="profile-battles-title">Battles <span>{{ $profile['battles']->count() }}</span></h2>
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
                        </span>
                        <span class="profile-battle-matchup">
                            @foreach ($battle['players'] as $player)
                                @unless ($loop->first)
                                    <span class="profile-battle-versus">VS</span>
                                @endunless
                                <span class="profile-battle-player">
                                    <span class="profile-battle-avatar-wrap">
                                        <x-player-avatar :guitarist="$player" />
                                        @if ($result && $result['winner_id'] === $player->id)
                                            <span class="profile-battle-winner">Winner</span>
                                        @endif
                                    </span>
                                    <span class="profile-battle-player-details">
                                        <strong><x-guitarist-handle :username="$player->username" /></strong>
                                    </span>
                                </span>
                            @endforeach
                        </span>
                        <span class="profile-battle-action">View battle <span aria-hidden="true">→</span></span>
                    </li>
                @empty
                    <li class="empty">No accepted battles yet.</li>
                @endforelse
            </ul>
        </section>
        @include('guitarists.partials.recordings')
    </div>
@endsection
