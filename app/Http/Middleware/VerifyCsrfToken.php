<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'admin/discover',
        'admin/discover/*',
        'admin/discover/scan',
        'admin/discover/import',
        'admin/discover/activate',
        'admin/vendors/*/scrape',
        'admin/vendors/*/discover-products',
        'api/woo-auth-callback',
        'api/subscribe',
        'subscribe/unsubscribe/*',
        'api/banner-events/impressions',
        'api/banner-events/click',
    ];
} 