<?php

// Exact proxy IPs only; an invalid value never expands the trust boundary.
$legacy = \App\Support\SiteEnvironment::isDevelopmentUrl((string) env('APP_URL', ''))
    ? '' : '192.168.1.1,192.168.1.2';

return [
    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', $legacy))),
        fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false
    )),
];
