<?php

use App\Support\TrustedProxies;

return [
    // Comma separated. Only for a host other than Render; see bootstrap/app.php for why this is never '*'.
    'proxies' => env('TRUSTED_PROXIES') ?: TrustedProxies::DEFAULT,
];
