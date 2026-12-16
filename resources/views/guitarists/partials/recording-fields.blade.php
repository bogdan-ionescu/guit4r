@php
    $prefix = 'recording-'.($recording['id'] ?? 'new');
@endphp

<div class="field">
    <label for="{{ $prefix }}-title">Title</label>
    <input id="{{ $prefix }}-title" name="title" value="{{ $recording['title'] ?? '' }}" maxlength="255" required>
</div>
@if ($recording === null)
    <div class="field">
        <label for="recording-audio">Audio file</label>
        <input id="recording-audio" name="audio" type="file" accept="audio/*,.wav" aria-describedby="recording-audio-help" required>
        <p id="recording-audio-help" class="muted hint">Choose an audio file up to 100 MB.</p>
    </div>
@endif
<div class="field">
    <label for="{{ $prefix }}-description">Description</label>
    <textarea id="{{ $prefix }}-description" name="description" rows="3" maxlength="2000">{{ $recording['description'] ?? '' }}</textarea>
</div>
<div class="profile-grid">
    <div class="field">
        <label for="{{ $prefix }}-tuning">Tuning</label>
        <input id="{{ $prefix }}-tuning" name="tuning" value="{{ $recording['tuning'] ?? '' }}" maxlength="100">
    </div>
    <div class="field">
        <label for="{{ $prefix }}-gear">Gear</label>
        <input id="{{ $prefix }}-gear" name="gear" value="{{ $recording['gear'] ?? '' }}" maxlength="200">
    </div>
</div>
