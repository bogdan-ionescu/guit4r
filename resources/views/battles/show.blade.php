@extends('layouts.guit4r')

@php
    $state = $data['status'];
    $viewerId = auth()->id();
    $battlePath = route('battles.show', $battle, absolute: false);
    $signIn = route('login', ['next' => $battlePath]);
    $title = $names[$battle->challenger_id].' vs '.$names[$battle->challenged_id];
    $next = $data['next_turn'];
@endphp

@section('title', $title)

@section('content')
    <header class="battle-header">
        <div class="battle-heading">
            <a class="back-link" href="{{ route('battles.index') }}">← All battles</a>
            <h1 class="sr-only">{{ $title }}</h1>
            <span class="status status-{{ $state }}">{{ \App\Models\Battle::STATUS_LABELS[$state] }}</span>
        </div>
        @unless ($state === 'concluded')
            <div class="battle-subhead">
                <div>
                    @if ($next)
                        <p class="next-turn">Next turn: {{ $names[$next['guitarist_id']] }} · Round {{ $next['round'] }}</p>
                    @elseif ($state === 'pending')
                        <p class="muted">Waiting for {{ $names[$battle->challenged_id] }} to accept.</p>
                    @elseif ($state === 'declined')
                        <p class="muted">This challenge was declined.</p>
                    @elseif ($state === 'voting')
                        <p class="muted">Closes <time datetime="{{ $battle->voting_ends_at->toIso8601String() }}">{{ $battle->voting_ends_at->utc()->format('M j, Y · H:i') }} UTC</time></p>
                    @endif
                </div>
                @if (in_array($state, ['pending', 'in_progress', 'voting'], true))
                    <a class="nav-link" href="{{ $battlePath }}">Refresh battle</a>
                @endif
            </div>
        @endunless
        @if ($viewerId === $battle->challenger_id)
            <x-share-link :url="$battle->shareUrl()" />
        @endif
    </header>

    <div @class(['battle-grid', 'battle-grid-actions' => $state === 'voting'])>
        @if ($state === 'pending' && $viewerId === $battle->challenged_id)
            @include('battles.partials.actions')
        @endif

        @if ($next && $viewerId === $next['guitarist_id'])
            <section class="panel" aria-labelledby="upload-title">
                <h2 id="upload-title">Upload your take</h2>
                <form class="stack" method="post" action="{{ $battlePath }}/submissions" enctype="multipart/form-data" data-submit="reload">
                    @csrf
                    <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                    <input type="hidden" name="round" value="{{ $next['round'] }}">
                    <div class="field">
                        <label for="audio">Audio file</label>
                        <input id="audio" name="audio" type="file" accept="audio/*,.wav" aria-describedby="audio-help" required>
                        <p id="audio-help" class="muted hint">Round {{ $next['round'] }}. Choose an audio file up to 20 MB.</p>
                    </div>
                    <button class="button button-primary" type="submit">Publish take</button>
                </form>
            </section>
        @endif

        @include('battles.partials.matchup')

        @if ($assets !== null)
            @include('battles.partials.assets')
        @endif

        @if ($state === 'voting')
            <aside class="battle-side" aria-label="Battle actions">
                @include('battles.partials.actions')
            </aside>
        @endif

        <section class="panel discussion-panel" aria-labelledby="comments-title">
            <div class="section-title">
                <h2 id="comments-title">Discussion</h2>
                <span class="muted">{{ $comments->count() }}</span>
            </div>
            <ol class="comments">
                @forelse ($comments as $comment)
                    <li>
                        @php($postedAt = $comment->created_at->utc())
                        <div class="comment-meta">
                            <strong>{{ '@'.$comment->author->username }}</strong>
                            <time datetime="{{ $postedAt->toIso8601String() }}">{{ $postedAt->format('M j, Y · H:i') }} UTC</time>
                        </div>
                        <p>{{ $comment->body }}</p>
                    </li>
                @empty
                    <li class="empty">No comments yet.</li>
                @endforelse
            </ol>
            @if (filled(auth()->user()?->username))
                <form class="stack comment-form" method="post" action="{{ $battlePath }}/comments" data-submit="reload">
                    @csrf
                    <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                    <div class="field">
                        <label for="comment">Comment</label>
                        <textarea id="comment" name="body" rows="3" maxlength="2000" required></textarea>
                    </div>
                    <button class="button button-secondary" type="submit">Post comment</button>
                </form>
            @elseif (! auth()->check())
                <a class="button button-secondary" href="{{ $signIn }}">Sign in to comment</a>
            @endif
        </section>
    </div>
@endsection
