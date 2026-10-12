<?php

namespace App\Http\Middleware;

use App\Models\PartnerUser;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Allows read access to the consolidated data for either:
 *  - an internal staff user holding the "view orders" permission, or
 *  - a partner admin (always scoped to their own store in the controllers).
 */
class CanViewData
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof PartnerUser) {
            return $next($request);
        }

        if ($user instanceof User && $user->can('view orders')) {
            return $next($request);
        }

        abort(403);
    }
}
