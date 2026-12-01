<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Records who viewed customer personal data, when, and through which request
 * (Shopify protected customer data requirement: "log access to personal data").
 * Kept for a year; pruned by the data-access-logs:prune schedule.
 */
class LogPersonalDataAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        if ($user) {
            try {
                DB::table('data_access_logs')->insert([
                    'actor_type' => $user instanceof \App\Models\PartnerUser ? 'partner_user' : 'user',
                    'actor_id' => $user->getKey(),
                    'actor_email' => $user->email ?? null,
                    'method' => $request->method(),
                    'path' => substr('/' . ltrim($request->path(), '/'), 0, 255),
                    'query' => $request->getQueryString() ? substr($request->getQueryString(), 0, 500) : null,
                    'status' => $response->getStatusCode(),
                    'ip' => $request->ip(),
                    'created_at' => now(),
                ]);
            } catch (Throwable $e) {
                // Never fail the request because the audit write failed; surface it in logs.
                Log::error('data access log write failed', ['error' => $e->getMessage()]);
            }
        }

        return $response;
    }
}
