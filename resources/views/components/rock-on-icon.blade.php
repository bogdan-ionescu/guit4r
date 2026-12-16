@props(['count' => 0])

<svg class="rock-on-icon {{ $count > 0 ? 'is-active' : 'is-muted' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <path d="M4 16V5.5a1.5 1.5 0 0 1 3 0V13a1.5 1.5 0 0 0 3 0V10a1.5 1.5 0 0 0-3 0 M10 10a1.5 1.5 0 0 1 3 0V12.5 M13 10V3.5a1.5 1.5 0 0 1 3 0V16c0 3.5-2.5 6-6 6s-6-2.5-6-6 M16 13.5l-3.8-1.3a1.7 1.7 0 0 0-1.1 3.2l2.4.9" />
</svg>
