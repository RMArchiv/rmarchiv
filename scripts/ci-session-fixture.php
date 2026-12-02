<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('APP_URL') !== 'https://dev.rmarchiv.de:8443'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_TEST_HOST') !== '127.0.0.1') {
    throw new RuntimeException('Only the disposable CI browser environment is permitted.');
}

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('database.default') !== 'mysql'
    || !config('session.isolated') || config('session.driver') !== 'database'
    || config('oidc.enabled') || config('mail.default', config('mail.driver')) !== 'array') {
    throw new RuntimeException('Unsafe browser fixture environment.');
}
foreach (['mysql', 'tracker', 'testing'] as $name) {
    $connection = config('database.connections.'.$name);
    if ($connection['host'] !== '127.0.0.1' || $connection['database'] !== 'rmarchiv_test'
        || $connection['username'] !== 'rmarchiv_test') {
        throw new RuntimeException('Unsafe browser fixture database.');
    }
}
if (!\Illuminate\Support\Facades\Schema::hasTable('users')
    || \Illuminate\Support\Facades\DB::table('users')->exists()) {
    throw new RuntimeException('Expected migrated empty CI fixture database.');
}

$account = \Tests\Support\ArchiveFixtures::account('ci-browser-session');
\Tests\Support\ArchiveFixtures::game($account);
echo "Isolated browser fixture ready\n";
