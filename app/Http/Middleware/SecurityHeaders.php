<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells browsers what resiTrack never needs, so a mistake elsewhere does less harm: no other site
 * may frame it (the report builder frames its own pages), files are never guessed into another
 * type, links out do not carry addresses with record IDs, and a live site is HTTPS only.
 *
 * The content policy covers framing, plugins and the base address only. Limiting scripts as well
 * needs a nonce on every inline script in app.blade.php and on Inertia's page data first.
 */
class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(self), geolocation=(), microphone=(), payment=(), usb=()',
        'Content-Security-Policy' => "frame-ancestors 'self'; object-src 'none'; base-uri 'self'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
