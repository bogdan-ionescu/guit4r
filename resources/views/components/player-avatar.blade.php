@props(['guitarist'])

@php
    $url = $guitarist->avatarUrl();
@endphp

<span {{ $attributes->class(['battle-avatar']) }}>
    @if ($url)
        <img src="{{ $url }}" alt="Photo of {{ '@'.$guitarist->username }}" data-avatar-image>
    @endif
    <span aria-hidden="true" @if ($url) hidden @endif>{{ strtoupper(substr($guitarist->username, 0, 2)) }}</span>
</span>
