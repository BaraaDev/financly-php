<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses the addresses in config('app.blocked_ips') before anything else runs: no session, no cache, no database.
 * Behind the Cloud edge the visitor's address arrives in CF-Connecting-IP, which the edge always sets itself.
 */
class BlockClients
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $blocked = config('app.blocked_ips');

        if ($blocked !== [] && in_array($request->header('CF-Connecting-IP') ?? $request->ip(), $blocked, true)) {
            return response('', Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
