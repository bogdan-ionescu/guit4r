<section class="panel" aria-labelledby="recordings-title">
    <h2 id="recordings-title">Recordings</h2>
    @can('manage', $guitarist)
        <section class="recording-upload" aria-labelledby="upload-recording-title">
            <h3 id="upload-recording-title">Upload recording</h3>
            <form class="stack" method="post" action="{{ route('guitarists.recordings.store', $guitarist->username) }}"
                enctype="multipart/form-data" data-submit="reload">
                @csrf
                <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                @include('guitarists.partials.recording-fields', ['recording' => null])
                <button class="button button-primary" type="submit">Publish recording</button>
            </form>
        </section>
    @endcan

    <ul class="profile-list recording-list">
        @forelse ($profile['recordings'] as $recording)
            <li class="profile-recording">
                <h3>{{ $recording['title'] }}</h3>
                <audio controls preload="none" src="{{ $recording['audio_url'] }}" aria-label="{{ $recording['title'] }}"></audio>
                @if (filled($recording['description']) || filled($recording['tuning']) || filled($recording['gear']))
                    <dl class="recording-metadata">
                        @foreach (['description' => 'Description', 'tuning' => 'Tuning', 'gear' => 'Gear'] as $field => $label)
                            @if (filled($recording[$field]))
                                <div>
                                    <dt>{{ $label }}</dt>
                                    <dd class="profile-copy">{{ $recording[$field] }}</dd>
                                </div>
                            @endif
                        @endforeach
                    </dl>
                @endif
                @can('manage', $guitarist)
                    <details class="recording-manage">
                        <summary class="button button-secondary">Edit recording</summary>
                        <form class="stack" method="post"
                            action="{{ route('guitarists.recordings.update', ['guitarist' => $guitarist->username, 'recording' => $recording['id']]) }}"
                            data-submit="reload">
                            @csrf
                            @method('PATCH')
                            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                            @include('guitarists.partials.recording-fields', ['recording' => $recording])
                            <button class="button button-primary" type="submit">Save recording</button>
                        </form>
                        <form class="stack" method="post"
                            action="{{ route('guitarists.recordings.destroy', ['guitarist' => $guitarist->username, 'recording' => $recording['id']]) }}"
                            data-submit="reload">
                            @csrf
                            @method('DELETE')
                            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                            <button class="button button-quiet" type="submit">Remove recording</button>
                        </form>
                    </details>
                @endcan
            </li>
        @empty
            <li class="empty">No recordings published yet.</li>
        @endforelse
    </ul>
</section>
