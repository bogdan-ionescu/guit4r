@php
    $prefix = 'recording-'.($recording['id'] ?? 'new');
    $defaultTrackType = isset($recording['id']) ? '' : 'song';
@endphp

@if ($recording === null)
    <div class="field">
        <label for="recording-audio">Audio file</label>
        <input id="recording-audio" name="audio" type="file" accept="audio/*,.wav" aria-describedby="recording-audio-help" required>
        <p id="recording-audio-help" class="muted hint">Choose an audio file up to 100 MB.</p>
    </div>
@endif
<div class="field">
    <label for="{{ $prefix }}-title">Title</label>
    <input id="{{ $prefix }}-title" name="title" value="{{ $recording['title'] ?? '' }}" maxlength="255" required>
</div>
<div class="field">
    <label for="{{ $prefix }}-description">Description</label>
    <textarea id="{{ $prefix }}-description" name="description" rows="3" maxlength="2000">{{ $recording['description'] ?? '' }}</textarea>
</div>
<div class="profile-grid">
    <div class="field">
        <label for="{{ $prefix }}-track-type">Track type</label>
        <select id="{{ $prefix }}-track-type" name="track_type">
            @if (($recording['track_type'] ?? $defaultTrackType) === '') <option value="">Choose a track type</option> @endif
            <option value="song" @selected(($recording['track_type'] ?? $defaultTrackType) === 'song')>Song</option>
            <option value="drum_loop" @selected(($recording['track_type'] ?? '') === 'drum_loop')>Drum loop</option>
            <option value="full_backing_track" @selected(($recording['track_type'] ?? '') === 'full_backing_track')>Full-band track</option>
        </select>
    </div>
    <div class="field">
        <label for="{{ $prefix }}-genre">Genre</label>
        <input id="{{ $prefix }}-genre" name="genre" value="{{ $recording['genre'] ?? '' }}" maxlength="100" placeholder="e.g. Pop rock">
    </div>
    <div class="field">
        <label for="{{ $prefix }}-tuning">Tuning</label>
        <input id="{{ $prefix }}-tuning" name="tuning" value="{{ $recording['tuning'] ?? '' }}" maxlength="100">
    </div>
    <div class="field">
        <label for="{{ $prefix }}-musical-key">Key</label>
        <input id="{{ $prefix }}-musical-key" name="musical_key" value="{{ $recording['musical_key'] ?? '' }}" maxlength="100" placeholder="e.g. E minor">
    </div>
    <div class="field">
        <label for="{{ $prefix }}-bpm">BPM</label>
        <input id="{{ $prefix }}-bpm" name="bpm" type="number" min="20" max="300" step="1" value="{{ $recording['bpm'] ?? '' }}" placeholder="e.g. 120">
    </div>
    <div class="field">
        <label for="{{ $prefix }}-gear">Gear</label>
        <input id="{{ $prefix }}-gear" name="gear" value="{{ $recording['gear'] ?? '' }}" maxlength="200">
    </div>
</div>
<div class="field backing-track-availability-field">
    <input type="hidden" name="backing_track_available" value="0">
    <label class="checkbox-label" for="{{ $prefix }}-backing-track-available">
        <input id="{{ $prefix }}-backing-track-available" type="checkbox" name="backing_track_available" value="1"
            @checked($recording['backing_track_available'] ?? false)>
        Make available as a backing track for battles
    </label>
    <p class="muted hint">Enabling this lets GUIT4R and its members use the recording in battles and publish the resulting performances on GUIT4R, royalty-free. Withdrawing availability stops new battle associations but does not revoke permissions for existing battles, subject to applicable law. See the <a href="{{ route('terms') }}">Terms of Service</a>.</p>
</div>
