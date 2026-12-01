<?php

return [
    // Scripts the browser may run (SecurityHeaders). "report" only logs what would be blocked,
    // "enforce" blocks it, "off" sends nothing. Move to "enforce" once the log stays quiet.
    'script_policy' => env('CSP_SCRIPTS', 'report'),
];
