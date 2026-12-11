@props(['challenger', 'opponent', 'featured' => false])

<div class="battle-matchup">
    <span class="battle-handle battle-handle-challenger">{{ '@'.$challenger->username }}</span>
    <x-player-avatar :guitarist="$challenger" :class="$featured ? 'battle-hero-avatar battle-hero-avatar-left' : ''" />
    <span @class(['faceoff-versus' => $featured, 'battle-list-versus' => ! $featured])>VS</span>
    <x-player-avatar :guitarist="$opponent" :class="$featured ? 'battle-hero-avatar battle-hero-avatar-right' : ''" />
    <span class="battle-handle battle-handle-opponent">{{ '@'.$opponent->username }}</span>
</div>
