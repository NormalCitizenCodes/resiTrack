<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An admin who creates a staff or agency account, or resets its password, knows that password.
 * Until the person chooses their own, the only page they can open is the one that asks for it.
 * It is on every web request, not on a route group, so Fortify's own routes (two-factor,
 * passkeys) are held too and a route added later cannot forget it.
 */
class EnsurePasswordChanged
{
    private const OPEN = ['password.choose', 'password.choose.store', 'logout', 'home', 'privacy', 'terms', 'faq', 'robots', 'sitemap', 'sus.show', 'sus.store', 'sus.thanks'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->routeIs(...self::OPEN)) {
            if ($request->expectsJson()) {
                abort(403, 'Choose your own password first.');
            }

            return redirect()->route('password.choose');
        }

        return $next($request);
    }
}
