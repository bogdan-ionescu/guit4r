@props(['challenger', 'opponent', 'featured' => false])

<div class="battle-matchup">
    <span class="battle-handle battle-handle-challenger">{{ '@'.$challenger->username }}</span>
    <span class="battle-avatar" aria-hidden="true">{{ strtoupper(substr($challenger->username, 0, 2)) }}</span>
    <span @class(['faceoff-versus' => $featured, 'battle-list-versus' => ! $featured])>VS</span>
    <span class="battle-avatar" aria-hidden="true">{{ strtoupper(substr($opponent->username, 0, 2)) }}</span>
    <span class="battle-handle battle-handle-opponent">{{ '@'.$opponent->username }}</span>
</div>
