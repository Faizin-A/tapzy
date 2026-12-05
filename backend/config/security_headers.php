<?php

return [
    'csp_report_only' => (bool) env('SECURITY_CSP_REPORT_ONLY', false),

    // Candidate only. Keep report-only disabled until browser checks confirm
    // all application, Vite development, image, and Reverb sources.
    'csp_report_only_policy' => env(
        'SECURITY_CSP_REPORT_ONLY_POLICY',
        "default-src 'self'; base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data: https:; connect-src 'self' https: ws: wss:; media-src 'self' blob:"
    ),
];
