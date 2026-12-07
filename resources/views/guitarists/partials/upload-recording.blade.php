<section class="panel" aria-labelledby="upload-recording-title">
    <h2 id="upload-recording-title">Upload recording</h2>
    <form class="stack" method="post" action="{{ route('guitarists.recordings.store', $guitarist->username) }}"
        enctype="multipart/form-data" data-submit="reload">
        @csrf
        <div class="form-errors" data-errors role="alert" tabindex="-1" hidden></div>
        @include('guitarists.partials.recording-fields', ['recording' => null])
        <button class="button button-primary" type="submit">Publish recording</button>
    </form>
</section>
