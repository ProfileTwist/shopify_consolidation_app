<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route to internal staff (User). Partner admins (PartnerUser) are
 * rejected before any spatie permission check runs.
 */
class EnsureStaff
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! ($request->user() instanceof User)) {
            abort(403, 'Staff only.');
        }

        return $next($request);
    }
}
