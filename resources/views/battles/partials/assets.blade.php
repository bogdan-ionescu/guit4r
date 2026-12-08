<section class="panel" aria-labelledby="battle-assets-title">
    <h2 id="battle-assets-title">Shared audio</h2>

    @if ($assets->isEmpty())
        <p class="empty">No audio has been shared yet.</p>
    @else
        <ul class="profile-list">
            @foreach ($assets as $asset)
                <li class="profile-recording">
                    <div class="recording-header">
                        <div>
                            <h3>{{ $asset['title'] }}</h3>
                            <p class="muted hint">Shared by {{ $names[$asset['guitarist_id']] }}</p>
                        </div>
                        <div class="recording-controls">
                            <audio controls preload="none" src="{{ $asset['audio_url'] }}" aria-label="{{ $asset['title'] }}"></audio>
                            <a class="button button-quiet" href="{{ $asset['download_url'] }}" aria-label="Download {{ $asset['title'] }}">Download</a>
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($battle->allowsAssetUploads())
        <form class="stack battle-assets-upload" method="post" action="{{ route('battle-assets.store', $battle) }}"
            enctype="multipart/form-data" aria-labelledby="battle-assets-upload-title" data-submit="reload">
            <h3 id="battle-assets-upload-title">Upload a track</h3>
            @csrf
            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
            <div class="field">
                <label for="asset-title">Audio title</label>
                <input id="asset-title" name="title" maxlength="120" required>
            </div>
            <div class="field">
                <label for="asset-file">Backing track or reference audio</label>
                <input id="asset-file" name="audio" type="file" accept="audio/*,.wav" aria-describedby="asset-help" required>
                <p id="asset-help" class="muted hint">Up to 20 MB. Only the two players in this battle can open shared audio.</p>
            </div>
            <button type="submit" class="button button-secondary">Share audio</button>
        </form>
    @endif
</section>
