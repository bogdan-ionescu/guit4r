const config = document.querySelector('meta[name="posthog-project"]');

if (config && !window.posthog) {
    const apiHost = config.dataset.host.replace(/\/+$/, '');
    const options = {
        api_host: apiHost,
        capture_pageview: true,
        capture_pageleave: true,
        autocapture: true,
    };

    // The hosted SDK consumes this initialization queue as soon as it loads.
    window.posthog = Object.assign([], {
        __SV: 1,
        _i: [[config.content, options, 'posthog']],
    });

    const sdk = document.createElement('script');
    sdk.async = true;
    sdk.crossOrigin = 'anonymous';
    sdk.src = apiHost.replace('.i.posthog.com', '-assets.i.posthog.com') + '/static/array.js';
    document.head.append(sdk);
}
