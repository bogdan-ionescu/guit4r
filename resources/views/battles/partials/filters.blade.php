<nav class="filters {{ $filterClass }}" aria-label="Filter battles by status">
    @foreach (['' => 'All', ...$statuses] as $value => $label)
        <a class="button {{ $status === $value ? 'button-primary' : 'button-secondary' }}"
            href="{{ route('battles.index', $value === '' ? [] : ['status' => $value]) }}"
            @if ($status === $value) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
