<nav class="filters {{ $filterClass }}" aria-label="Filter battles">
    @if ($canFilterMine)
        @include('battles.partials.my-filter-toggle')
        <span class="battle-filter-divider" aria-hidden="true">|</span>
    @endif
    @foreach (['all' => 'All', ...$statuses] as $value => $label)
        <a class="button {{ $status === $value ? 'button-primary' : 'button-secondary' }}"
            href="{{ route('battles.index', array_filter(['status' => $value, 'mine' => $mine ? '1' : null])) }}"
            @if ($status === $value) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
