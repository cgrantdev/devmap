<?php

/*
 * Settings for /admin/affiliates. See docs/affiliate-management.md.
 * Both values live in .env only. The repo is public.
 */
return [

    // The one login that may open /admin/affiliates. Unset means nobody can.
    'owner_email' => env('AFFILIATES_OWNER_EMAIL'),

    'goaffpro' => [
        // Affiliate API key from the GoAffPro affiliate dashboard
        // (Settings, API Keys). Read only. One key for the whole account.
        'token' => env('GOAFFPRO_AFFILIATE_TOKEN'),
        'base_url' => env('GOAFFPRO_API_URL', 'https://api.goaffpro.com/v1'),
    ],
];
