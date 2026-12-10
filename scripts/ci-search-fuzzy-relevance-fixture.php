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
    || config('session.isolated') !== true || config('oidc.enabled')) {
    throw new RuntimeException('Unsafe browser fixture environment.');
}
foreach (['mysql', 'tracker', 'testing'] as $name) {
    $connection = config('database.connections.'.$name);
    if ($connection['host'] !== '127.0.0.1' || $connection['database'] !== 'rmarchiv_test'
        || $connection['username'] !== 'rmarchiv_test') {
        throw new RuntimeException('Unsafe browser fixture database.');
    }
}

$sourceIds = \DB::table('games')->join('users', 'users.id', '=', 'games.user_id')
    ->where('users.name', 'ci-browser-session')->where('games.title', 'Synthetic Public Game')
    ->whereNull('games.deleted_at')->pluck('games.id');
if ($sourceIds->count() !== 1) {
    throw new RuntimeException('Expected exactly one original synthetic public game.');
}
\Tests\Support\FuzzyRankingFixture::create((int) $sourceIds->first());
echo "Independent final fuzzy ranking fixture ready.\n";
