<?php
// CLI-only aggregate query probe. No SQL statements, bindings or response bodies are printed.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$paths = ['/', '/games', '/search/title/asc/Mond', '/developer', '/makers', '/resources',
    '/awards', '/board', '/stats', '/faq', '/tags', '/login', '/games/2759', '/games/999999999'];
$path = $argv[1] ?? '';
if (!in_array($path, $paths, true)) {
    fwrite(STDERR, "Only fixed DEV guest routes are allowed.\n");
    exit(1);
}
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$request = Request::create('https://dev.rmarchiv.de'.$path, 'GET', [], [], [], [
    'HTTP_ACCEPT_LANGUAGE' => 'de',
    'HTTP_USER_AGENT' => 'RMArchiv DEV query baseline',
    'REMOTE_ADDR' => '127.0.0.1',
]);
$app->instance('request', $request);
$kernel->bootstrap();
if (config('app.url') !== 'https://dev.rmarchiv.de'
    || config('database.connections.mysql.host') !== 'mariadb') {
    fwrite(STDERR, "DEV runtime guard failed.\n");
    exit(1);
}
$count = 0;
$sqlMs = 0.0;
$shapes = [];
DB::listen(function ($query) use (&$count, &$sqlMs, &$shapes) {
    $count++;
    $sqlMs += $query->time;
    $key = hash('sha256', $query->sql);
    $shapes[$key] = ($shapes[$key] ?? 0) + 1;
});
$start = hrtime(true);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
$status = $response->getStatusCode();
$expected = $path === '/games/999999999' ? 404 : 200;
echo json_encode([
    'path' => $path,
    'status' => $status,
    'queries' => $count,
    'sql_ms' => round($sqlMs, 2),
    'distinct_query_shapes' => count($shapes),
    'largest_repeat_count' => $shapes ? max($shapes) : 0,
    'kernel_ms' => round((hrtime(true) - $start) / 1e6, 2),
], JSON_THROW_ON_ERROR).PHP_EOL;
exit($status === $expected ? 0 : 1);
