<details @class(['panel', 'battle-assets-library' => $isBattlePlayer]) @if ($isBattlePlayer) open @endif>
    <summary class="battle-assets-summary"><h2>Shared audio</h2></summary>
    <p class="hint battle-assets-intro">Backing tracks and audio references that help the players prepare. These files don’t count as round takes.</p>

    @if ($assets->isEmpty())
        <p class="empty">No audio has been shared yet.</p>
    @else
        <ul class="profile-list">
            @foreach ($assets as $asset)
                <li class="profile-recording">
                    <div class="recording-header">
                        <div>
                            <h3>{{ $asset['title'] }}</h3>
                            <p class="muted hint">Shared by <x-guitarist-handle :username="$names[$asset['guitarist_id']]" /></p>
                        </div>
                        @if ($asset['copyright_blocked'] ?? false)
                            <p class="copyright-restriction" role="status">This audio is unavailable due to a copyright restriction.</p>
                        @else
                            <div class="recording-controls">
                                <audio controls preload="none" src="{{ $asset['audio_url'] }}" aria-label="{{ $asset['title'] }}"></audio>
                                <a class="button button-quiet" href="{{ $asset['download_url'] }}" aria-label="Download {{ $asset['title'] }}">Download WAV</a>
                            </div>
                        @endif
                        @if (auth()->id() === $asset['guitarist_id'])
                            <form method="post" action="{{ route('battle-assets.destroy', $asset['id'], absolute: false) }}" data-submit="reload" data-confirm="Delete this shared audio file?">
                                @csrf
                                @method('DELETE')
                                <button class="button button-quiet" type="submit" aria-label="Delete {{ $asset['title'] }}">Delete</button>
                                <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
                            </form>
                        @endif
                        <a class="muted hint" href="{{ route('copyright-reports.create', ['battle' => $battle->id], absolute: false) }}">Report copyright infringement</a>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</details>

@if ($isBattlePlayer && $battle->allowsAssetUploads())
    <section class="panel battle-assets-upload-panel" aria-labelledby="battle-assets-upload-title">
        <h2 id="battle-assets-upload-title">Share reference audio</h2>
        <p class="hint">Share a backing track, demo, or other reference. Visitors can play or download it, and your turn stays open.</p>
        <form class="stack battle-assets-upload" method="post" action="{{ route('battle-assets.store', $battle) }}"
            enctype="multipart/form-data" data-submit="reload">
            @csrf
            <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
            <div class="field">
                <label for="asset-title">Audio title</label>
                <input id="asset-title" name="title" maxlength="120" required>
            </div>
            <div class="field">
                <label for="asset-file">Backing track or reference audio</label>
                <input id="asset-file" name="audio" type="file" accept="audio/*,.wav" aria-describedby="asset-help" required>
                <p id="asset-help" class="muted hint">Up to 100 MB.</p>
            </div>
            <x-audio-publication-rights-note />
            <button type="submit" class="button button-secondary">Share audio</button>
        </form>
    </section>
@endif
