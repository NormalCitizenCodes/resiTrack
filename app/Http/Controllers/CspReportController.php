<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Browsers post here when a page tries to run a script the policy does not allow
 * (SecurityHeaders). Anyone can send anything to it, so each kind is logged once a day, short and
 * without record numbers or anything typed, and the route is limited (csp-reports).
 */
class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $body = strlen($request->getContent()) <= 8192 ? json_decode($request->getContent(), true) : null;
        $report = is_array($body) && is_array($body['csp-report'] ?? null) ? $body['csp-report'] : [];

        $directive = $this->text($report['effective-directive'] ?? $report['violated-directive'] ?? null, 40);
        $blocked = $this->source($report['blocked-uri'] ?? null);

        // A browser add-on injecting its own script is not something resiTrack can fix.
        if ($directive !== '' && ! preg_match('/^[a-z-]*extension$/', $blocked)) {
            $page = $this->text(preg_replace('/\d+/', '#', (string) parse_url($this->text($report['document-uri'] ?? null, 300), PHP_URL_PATH)), 80);

            if (Cache::add('csp-report:'.sha1($directive.'|'.$blocked.'|'.$page), true, now()->addDay())) {
                Log::warning('A script was outside the content policy.', ['directive' => $directive, 'blocked' => $blocked, 'page' => $page]);
            }
        }

        return response()->noContent();
    }

    /** "inline", "eval", an add-on's scheme, or the address without its path. */
    private function source(mixed $uri): string
    {
        $uri = $this->text($uri, 300);
        $scheme = parse_url($uri, PHP_URL_SCHEME);
        $host = parse_url($uri, PHP_URL_HOST);

        return match (true) {
            is_string($scheme) && str_ends_with($scheme, 'extension') => $scheme,
            is_string($scheme) && is_string($host) => $this->text("{$scheme}://{$host}", 100),
            default => $this->text($uri, 40),
        };
    }

    private function text(mixed $value, int $length): string
    {
        return is_string($value) ? mb_substr((string) preg_replace('/[^\x21-\x7E]+/', '', $value), 0, $length) : '';
    }
}
