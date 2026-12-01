<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Remembers, in an encrypted cookie, which accounts signed in from this browser. It proves nothing
 * and opens nothing: it only gives the browser its own sign-in allowance (see the login limiter).
 */
final class KnownDevice
{
    private const COOKIE = 'known_device';

    private const MAX_ACCOUNTS = 10;

    /** This browser's id, when the account has signed in from it before. */
    public static function idFor(Request $request, string $account): ?string
    {
        $known = self::read($request);

        return $account !== '' && in_array(self::hash($account), $known['accounts'], true) ? $known['id'] : null;
    }

    /**
     * @param  array<int, string>  $accounts  the account keys this person can sign in with
     */
    public static function remember(array $accounts): void
    {
        $known = self::read(request());
        $hashes = array_map(self::hash(...), $accounts);

        Cookie::queue(self::COOKIE, (string) json_encode([
            'id' => $known['id'],
            'accounts' => array_slice(array_values(array_unique([...$hashes, ...$known['accounts']])), 0, self::MAX_ACCOUNTS),
        ]), 60 * 24 * 365);
    }

    /**
     * @return array{id: string, accounts: array<int, string>}
     */
    private static function read(Request $request): array
    {
        $cookie = $request->cookie(self::COOKIE);
        $data = is_string($cookie) ? json_decode($cookie, true) : null;

        return is_array($data) && is_string($data['id'] ?? null) && is_array($data['accounts'] ?? null)
            ? ['id' => $data['id'], 'accounts' => array_values(array_filter($data['accounts'], is_string(...)))]
            : ['id' => Str::random(32), 'accounts' => []];
    }

    private static function hash(string $account): string
    {
        return hash_hmac('sha256', $account, (string) config('app.key'));
    }
}
