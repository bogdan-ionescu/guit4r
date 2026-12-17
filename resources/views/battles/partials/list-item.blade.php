<li>
    @php
        $state = $battle->statusAt($time);
        $voteCount = in_array($state, [\App\Models\Battle::VOTING, \App\Models\Battle::CONCLUDED], true) ? $battle->ballots_count : null;
    @endphp
    <a class="panel battle-list-item" href="{{ route('battles.show', $battle) }}"
        aria-label="{{ '@'.$battle->challenger->username.' vs @'.$battle->challenged->username }}"
        aria-describedby="battle-{{ $battle->id }}-status battle-{{ $battle->id }}-stats">
        <span class="status status-{{ $state }}" id="battle-{{ $battle->id }}-status">{{ $statuses[$state] }}</span>
        <x-battle-matchup :challenger="$battle->challenger" :opponent="$battle->challenged" />
        <span class="battle-stats muted" id="battle-{{ $battle->id }}-stats">
            <span>{{ $battle->submissions_count }}/4 takes</span>
            · <span>{{ $battle->comments_count }} {{ Str::plural('comment', $battle->comments_count) }}</span>
            · <span>{{ $voteCount ?? '—' }} {{ Str::plural('vote', $voteCount ?? 0) }}</span>
        </span>
    </a>
</li>
