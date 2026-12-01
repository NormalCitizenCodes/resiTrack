<?php

namespace App\Support;

/**
 * The site's own address. Render tells every service its address (RENDER_EXTERNAL_URL), so when the
 * site is set up again under another .onrender.com address, an APP_URL left from the old one must
 * not win: passkeys would belong to the wrong site. A custom domain in APP_URL is always kept.
 */
class SiteUrl
{
    public static function resolve(bool|string|null $configured, bool|string|null $render): string
    {
        $configured = rtrim(trim((string) $configured), '/');
        $render = rtrim(trim((string) $render), '/');
        $host = (string) parse_url($configured, PHP_URL_HOST);

        if ($render !== '' && ($host === '' || $host === 'localhost' || str_ends_with($host, '.onrender.com'))) {
            return $render;
        }

        return $configured !== '' ? $configured : 'http://localhost';
    }
}
