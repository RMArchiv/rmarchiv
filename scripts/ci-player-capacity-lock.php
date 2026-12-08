<?php

declare(strict_types=1);

// No route, no deployed invocation, no database or archive changes.
if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('RMARCHIV_TEST_ISOLATED') !== '1'
    || getenv('APP_URL') !== 'https://dev.rmarchiv.de:8443' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Disposable HTTPS CI only.');
}
require dirname(__DIR__).'/tests/bootstrap.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('session.isolated') !== true
    || config('database.connections.mysql.host') !== '127.0.0.1'
    || config('database.connections.mysql.database') !== 'rmarchiv_test') {
    throw new RuntimeException('Unsafe capacity fixture environment.');
}

$app->make(\App\Services\PlayerReadCapacity::class)->run(function (): void {
    // Hold a real service slot until the browser controller releases it,
    // with an independent upper bound if that controller disappears.
    fwrite(STDOUT, "READY\n");
    fflush(STDOUT);
    $read = [STDIN];
    $write = $except = null;
    if (stream_select($read,$write,$except,30) !== 1 || fread(STDIN,1) !== 'R') {
        throw new RuntimeException('Capacity fixture release missing.');
    }
});
