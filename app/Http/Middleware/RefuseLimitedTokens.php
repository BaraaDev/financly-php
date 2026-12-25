<?php

namespace App\Http\Middleware;

use App\Actions\Transactions\RecordApplePayPayment;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a token made for one narrow job away from the rest of the API.
 * Today that is the token the iPhone's Shortcuts app holds: it records Apple Pay payments and reads nothing.
 */
class RefuseLimitedTokens
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        if ($user?->tokenCan(RecordApplePayPayment::TOKEN_ABILITY) && ! $user->tokenCan('api:write')) {
            throw new AuthorizationException;
        }

        return $next($request);
    }
}
