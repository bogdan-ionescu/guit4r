@extends('layouts.guit4r')

@section('title', 'Report Copyright')

@section('content')
    <section class="panel legal-report" aria-labelledby="copyright-report-title">
        <h1 id="copyright-report-title">Report copyright infringement</h1>
        <p class="hint">Tell us which content you believe infringes copyright and why. Include enough information for us to identify and review it.</p>
        @if (session('status'))
            <p class="confirmation" role="status">{{ session('status') }}</p>
        @endif
        <form class="stack" method="post" action="{{ route('copyright-reports.store') }}">
            @csrf
            @if ($recordingId)
                <input type="hidden" name="recording_id" value="{{ $recordingId }}">
            @endif
            @if ($battleId)
                <input type="hidden" name="battle_id" value="{{ $battleId }}">
            @endif
            <div class="field">
                <label for="reporter-email">Your email (optional)</label>
                <input id="reporter-email" name="reporter_email" type="email" maxlength="255" value="{{ old('reporter_email') }}">
            </div>
            <div class="field">
                <label for="report-details">Content and copyright details</label>
                <textarea id="report-details" name="details" rows="7" minlength="20" maxlength="5000" required>{{ old('details') }}</textarea>
            </div>
            <button class="button button-primary" type="submit">Submit copyright report</button>
        </form>
    </section>
@endsection
