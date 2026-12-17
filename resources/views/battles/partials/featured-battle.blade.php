@php
    $state = $featured->statusAt($time);
    $featuredUrl = route('battles.show', $featured);
@endphp
<section class="featured-battle" aria-label="Featured battle: {{ $statuses[$state] }}">
    <x-battle-backdrops :challenger="$featured->challenger" :opponent="$featured->challenged" />
    <span class="status status-{{ $state }} featured-battle-status" id="featured-battle-status">{{ $statuses[$state] }}</span>
    <a class="featured-matchup" href="{{ $featuredUrl }}"
        aria-label="{{ '@'.$featured->challenger->username.' vs @'.$featured->challenged->username }}"
        aria-describedby="featured-battle-status">
        <x-battle-matchup :challenger="$featured->challenger" :opponent="$featured->challenged" :featured="true" />
    </a>
    <p class="featured-battle-stats">
        <span>{{ $featured->submissions_count }}/4 takes</span> ·
        <span>{{ $featured->comments_count }} {{ Str::plural('comment', $featured->comments_count) }}</span> ·
        <span>{{ number_format($featured->view_count) }} {{ Str::plural('view', $featured->view_count) }}</span>
    </p>
    <div class="featured-battle-actions">
        @guest
            <a class="button button-primary" href="{{ route('signup') }}">Create your profile</a>
        @endguest
        <a class="button button-quiet featured-listen" href="{{ $featuredUrl }}">
            @if ($featured->submissions_count)
                <span class="featured-play" aria-hidden="true"></span>
            @endif
            {{ $featured->submissions_count ? 'Listen to the battle' : 'View the battle' }}
        </a>
    </div>
    @guest
        <p class="hint">A member invite or challenge unlocks battles.</p>
    @endguest
</section>
