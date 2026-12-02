<?php

declare(strict_types=1);

// Read only the anonymous sessions created by the two matching probe requests.
// No session ID, cookie value, payload, IP address or account is printed.
if (PHP_SAPI !== 'cli' || $argc !== 2 || !preg_match('/\A[a-f0-9]{32}\z/', $argv[1])) {
    exit(2);
}

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (config('app.url') !== 'https://dev.rmarchiv.de'
    || !config('session.isolated') || config('session.driver') !== 'database'
    || config('database.connections.mysql.host') !== 'mariadb'
    || config('database.default') !== 'mysql'
    || config('session.connection') !== null
    || config('session.table') !== 'sessions') {
    throw new RuntimeException('Unexpected DEV configuration.');
}

$prefix = 'RMArchiv-Proxy-Probe-'.$argv[1];
$rows = \Illuminate\Support\Facades\DB::table('sessions')
    ->whereIn('user_agent', [$prefix.'-normal', $prefix.'-spoof'])
    ->whereNull('user_id')->where('last_activity', '>=', time() - 300)
    ->get(['user_agent', 'ip_address']);

if ($rows->count() !== 2 || $rows->pluck('user_agent')->unique()->count() !== 2) {
    throw new RuntimeException('Expected exactly two fresh anonymous probe sessions.');
}
$normal = $rows->firstWhere('user_agent', $prefix.'-normal')->ip_address;
$spoof = $rows->firstWhere('user_agent', $prefix.'-spoof')->ip_address;
$valid = filter_var($normal, FILTER_VALIDATE_IP) !== false;
$notProxy = !in_array($normal, config('trustedproxy.proxies', []), true);
$unchanged = $normal === $spoof && $spoof !== '198.51.100.77';

echo json_encode([
    'twoFreshAnonymousSessions' => true,
    'validClientIp' => $valid,
    'notProxyIp' => $notProxy,
    'spoofedForwardedForIgnored' => $unchanged,
], JSON_THROW_ON_ERROR).PHP_EOL;
exit($valid && $notProxy && $unchanged ? 0 : 1);
