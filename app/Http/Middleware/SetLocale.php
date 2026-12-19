<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uses the signed-in user's language, then the Accept-Language header, then Arabic.
 */
class SetLocale
{
    /** @var list<string> */
    public const SUPPORTED = ['ar', 'en'];

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $requested = $request->query('lang');

        if (is_string($requested) && in_array($requested, self::SUPPORTED, true) && $request->hasSession()) {
            $request->session()->put('locale', $requested);
        }

        $locale = $request->user()?->locale
            ?? ($request->hasSession() ? $request->session()->get('locale') : null)
            ?? $request->getPreferredLanguage(self::SUPPORTED);

        app()->setLocale(in_array($locale, self::SUPPORTED, true) ? $locale : config('app.fallback_locale'));

        return $next($request);
    }
}
