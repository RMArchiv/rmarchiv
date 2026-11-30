<?php

declare(strict_types=1);

// Tests must never load the deployed application's environment or caches.
$root = dirname(__DIR__);
foreach (['.env', '.env.testing', 'bootstrap/cache/config.php', 'bootstrap/cache/routes-v7.php'] as $file) {
    if (file_exists($root.'/'.$file)) {
        throw new RuntimeException('Unsafe test checkout: '.$file.' exists. Use a disposable checkout without deployment configuration.');
    }
}

$env = static fn (string $key): string => (string) ($_ENV[$key] ?? $_SERVER[$key] ?? getenv($key));
if ($env('APP_ENV') !== 'testing' || $env('RMARCHIV_TEST_ISOLATED') !== '1') {
    throw new RuntimeException('Tests require an isolated checkout and RMARCHIV_TEST_ISOLATED=1.');
}
foreach (['APP_CONFIG_CACHE', 'APP_ROUTES_CACHE', 'APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE', 'DB_URL', 'DATABASE_URL'] as $key) {
    if ($env($key) !== '') {
        throw new RuntimeException('Unsafe override in test environment: '.$key);
    }
}
foreach (['DB_HOST', 'DB_TEST_HOST'] as $key) {
    if (!in_array($env($key), ['127.0.0.1', 'rmarchiv-test-db'], true)) {
        throw new RuntimeException('Unexpected test database host: '.$key);
    }
}
foreach (['DB_DATABASE', 'DB_TEST_DATABASE', 'DB_USERNAME', 'DB_TEST_USERNAME'] as $key) {
    if ($env($key) !== 'rmarchiv_test') {
        throw new RuntimeException('Unexpected test database identity: '.$key);
    }
}

foreach (['bootstrap/cache', 'storage/framework/cache', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'] as $directory) {
    $path = $root.'/'.$directory;
    if (!is_dir($path) && !mkdir($path, 0775, true) && !is_dir($path)) {
        throw new RuntimeException('Cannot create test runtime directory: '.$directory);
    }
}

require $root.'/vendor/autoload.php';
