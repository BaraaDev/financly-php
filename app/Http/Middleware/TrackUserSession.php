<?php

namespace App\Http\Middleware;

use App\Support\SessionRegistry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the signed-in user's web session listed in the session registry (Settings › Security).
 */
class TrackUserSession
{
    public function __construct(private SessionRegistry $registry) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $userId = $request->user()?->getAuthIdentifier();

        if ($userId !== null && $request->hasSession()) {
            $this->registry->touch((int) $userId, $request->session(), $request);
        }

        return $response;
    }
}
