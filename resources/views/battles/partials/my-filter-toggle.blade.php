@php
    $mineQuery = array_filter([
        'status' => $status ?: null,
        'mine' => $mine ? null : '1',
    ]);
@endphp
<a class="my-battles-filter {{ $mine ? 'my-battles-filter-active' : '' }}"
    href="{{ route('battles.index', $mineQuery) }}"
    role="switch"
    aria-checked="{{ $mine ? 'true' : 'false' }}"
    aria-label="Filter to my battles">
    <span class="my-battles-filter-switch" aria-hidden="true"><span></span></span>
    <span>My battles</span>
</a>
