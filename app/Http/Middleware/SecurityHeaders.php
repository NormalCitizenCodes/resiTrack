<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells browsers what resiTrack never needs, so a mistake elsewhere does less harm: no other site
 * may frame it (the report builder frames its own pages), files are never guessed into another
 * type, links out do not carry addresses with record IDs, and a live site is HTTPS only.
 *
 * Scripts: only resiTrack's own files, and inline scripts carrying this page's one-time nonce
 * (app.blade.php and the tags Vite writes). So text that slipped into a page as a script would not
 * run. config/security.php says whether that is only reported (CspReportController logs it) or
 * enforced. Page data in <script type="application/json"> is not a script, so it needs no nonce.
 */
class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'SAMEORIGIN',
        'Referrer-Policy' => 'strict-origin-when-cross-origin',
        'Permissions-Policy' => 'camera=(self), geolocation=(), microphone=(), payment=(), usb=()',
    ];

    private const POLICY = "frame-ancestors 'self'; object-src 'none'; base-uri 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        // Made before the page is drawn, so the page can carry it.
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            $response->headers->set($name, $value);
        }

        // Vite's development server loads scripts from another address, so nothing is limited there.
        $mode = Vite::isRunningHot() ? 'off' : config('security.script_policy');
        $scripts = "script-src 'self' 'nonce-{$nonce}'; report-uri ".route('csp-report', absolute: false);

        $response->headers->set('Content-Security-Policy', self::POLICY.($mode === 'enforce' ? '; '.$scripts : ''));

        if ($mode === 'report') {
            $response->headers->set('Content-Security-Policy-Report-Only', $scripts);
        }

        // The preload hints need no nonce (files are allowed as our own), and repeating it on each
        // of dozens of them would add kilobytes of headers, which a proxy may refuse.
        if ($response->headers->has('Link')) {
            $response->headers->set('Link', str_replace("; nonce=\"{$nonce}\"", '', (string) $response->headers->get('Link')));
        }

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
