@extends('layouts.guit4r')

@section('title', 'Terms of Service')

@section('content')
    <article class="legal-page">
        <h1>Terms of Service</h1>
        <p class="muted">Last updated December 21, 2026.</p>

        <section>
            <h2>Content you upload</h2>
            <p>You are responsible for the recordings and other content you upload. By uploading content, you confirm that you hold all necessary rights and permissions to upload it and to grant the permissions described in these Terms, and that your upload does not violate another person’s rights or applicable law.</p>
            <p>You grant GUIT4R a non-exclusive, worldwide, royalty-free license to host, store, reproduce, stream, display and publish your uploaded content as needed to operate GUIT4R and make it available to the people and features you choose to use. This includes the technical permission for our service providers to store and deliver that content on our behalf.</p>
        </section>

        <section>
            <h2>Backing tracks used in battles</h2>
            <p>When you mark a recording as available as a backing track, you grant GUIT4R and its members permission to use that recording in GUIT4R battles and to publish the resulting performances on GUIT4R, royalty-free. You can withdraw availability to prevent new battle associations. Withdrawal or deletion does not revoke permissions for battles already associated with the recording or performances already made under those permissions, subject to applicable law.</p>
        </section>

        <section>
            <h2>Copyright reports and restrictions</h2>
            <p>Report content you believe infringes copyright using our <a href="{{ route('copyright-reports.create') }}">copyright report form</a>. GUIT4R may restrict access to reported content while a claim is reviewed. Content that is blocked remains unavailable unless and until the restriction is restored.</p>
        </section>
    </article>
@endsection
