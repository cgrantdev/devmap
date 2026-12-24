<?php

namespace App\Http\Middleware;

use App\Support\AffiliatesAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locks /admin/affiliates to the one login in config affiliates.owner_email.
 * Sits on top of the auth and role gates on the admin route group.
 */
class AffiliatesOwnerOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!AffiliatesAccess::allows($request->user())) {
            abort(403);
        }

        return $next($request);
    }
}
