@props(['url' => null])

<div class="share-link" data-share-link @if (! $url) hidden @endif>
    <a href="{{ $url }}" data-share-url>{{ $url }}</a>
    <button class="button button-secondary" type="button" data-copy-link>Copy link</button>
    <p class="muted hint" data-share-status role="status" hidden></p>
</div>
