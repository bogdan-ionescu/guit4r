@props(['username'])

@php($username = ltrim($username, '@'))

<a href="{{ route('guitarists.show', $username, absolute: false) }}" {{ $attributes->class('guitarist-handle') }}>{{ '@'.$username }}</a>
