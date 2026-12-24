<?php

/*
 * Settings for /admin/affiliates. See docs/affiliate-management.md.
 * Nothing here needs setting on the server for the page to work.
 */
return [

    // The one login that may open /admin/affiliates. AFFILIATES_OWNER_EMAIL
    // in .env picks a different one. Set there but empty, it closes the
    // page to everyone.
    'owner_email' => env('AFFILIATES_OWNER_EMAIL', 'info@peptidemap.com'),

    'goaffpro' => [
        // The affiliate API key is pasted into /admin/affiliates and kept
        // encrypted in affiliate_connections. This .env value is only a
        // fallback for a machine with no key saved.
        'token' => env('GOAFFPRO_AFFILIATE_TOKEN'),
        'base_url' => env('GOAFFPRO_API_URL', 'https://api.goaffpro.com/v1'),
    ],
];
