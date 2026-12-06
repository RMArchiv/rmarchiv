<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('APP_URL') !== 'https://dev.rmarchiv.de:8443'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_TEST_HOST') !== '127.0.0.1'
    || getenv('RMARCHIV_TEST_ISOLATED') !== '1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Only the disposable CI browser environment is permitted.');
}

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

function requireFixture(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

requireFixture($app->environment('testing') && config('database.default') === 'mysql'
    && config('session.isolated') === true && !config('oidc.enabled'), 'Unsafe browser fixture environment.');
foreach (['mysql', 'tracker', 'testing'] as $name) {
    $connection = config('database.connections.'.$name);
    requireFixture($connection['host'] === '127.0.0.1' && $connection['database'] === 'rmarchiv_test'
        && $connection['username'] === 'rmarchiv_test', 'Unsafe browser fixture database.');
}
config(['preservation.fixity_enabled' => true]);

$path = rtrim((string) getenv('RUNNER_TEMP'), '/').'/rm-duplicate-fixture.json';
$mode = $argv[1] ?? '';
if ($mode === 'setup') {
    requireFixture(!file_exists($path) && !DB::table('games')->whereIn('id', [3794, 3795])->exists()
        && !DB::table('qa_duplicate_fixture_events')->exists(), 'Unexpected pre-existing CI fixture.');
    $owner = ArchiveFixtures::account('ci-duplicate-owner', 'owner');
    DB::table('user_settings')->where('user_id', $owner->id)->update(['language' => '']);
    $base = (array) DB::table('games')->where('internal_qa', 0)->first();
    requireFixture($base !== [], 'Expected preceding synthetic browser fixtures.');
    foreach ([3794 => 'RMArchiv-QA-TEST-570 GAME', 3795 => 'RMArchiv-QA-TEST-581 VOTE ONLY'] as $id => $title) {
        DB::table('games')->insert(array_merge($base, ['id' => $id, 'title' => $title,
            'internal_qa' => 1, 'user_id' => $owner->id]));
    }
    Storage::disk('local')->makeDirectory('games');
    requireFixture(Artisan::call('qa:duplicate-fixture') === 0, 'Fixture preview failed.');
    requireFixture(Artisan::call('qa:duplicate-fixture', ['--force' => true]) === 0, 'Fixture creation failed.');
    $created = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
    $ids = $created['files'];
    requireFixture($created['changed'] && count($ids) === 2, 'Expected exactly two created versions.');
    sort($ids, SORT_NUMERIC);
    $previous = umask(0077);
    try {
        $fp = fopen($path, 'xb');
        requireFixture(is_resource($fp), 'Cannot exclusively create disposable browser fixture config.');
        $data = json_encode(['email' => 'ci-duplicate-owner@example.invalid',
            'password' => 'fixture-password-not-for-deployment', 'pair' => implode('-', $ids)], JSON_THROW_ON_ERROR);
        requireFixture(fwrite($fp, $data) === strlen($data) && fflush($fp), 'Cannot write disposable browser fixture config.');
        fclose($fp);
    } finally {
        umask($previous);
    }
    echo "Isolated duplicate fixture created with two real fixity receipts.\n";
} elseif ($mode === 'cleanup') {
    $data = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    $ids = array_map('intval', explode('-', $data['pair']));
    $review = DB::table('archive_duplicate_reviews')->whereIn('left_file_id', $ids)->get();
    requireFixture($review->count() === 1 && (int) $review[0]->left_file_id === $ids[0]
        && (int) $review[0]->right_file_id === $ids[1] && (int) $review[0]->revision === 1
        && $review[0]->decision === 'needs_investigation'
        && $review[0]->reason === 'RMArchiv-QA-TEST browser acceptance #612', 'Expected exactly one synthetic browser review.');
    requireFixture(Artisan::call('qa:duplicate-fixture', ['--cleanup' => true]) === 0, 'Cleanup preview failed.');
    requireFixture(Artisan::call('qa:duplicate-fixture', ['--cleanup' => true, '--force' => true]) === 0, 'Cleanup failed.');
    requireFixture(!DB::table('games_files')->whereIn('id', $ids)->exists()
        && !DB::table('archive_file_checks')->whereIn('gamefile_id', $ids)->exists()
        && !DB::table('archive_duplicate_reviews')->whereIn('left_file_id', $ids)->orWhereIn('right_file_id', $ids)->exists()
        && DB::table('qa_duplicate_fixture_events')->count() === 3, 'Cleanup evidence mismatch.');
    foreach ([3794, 3795] as $id) {
        requireFixture(!Storage::disk('local')->exists('games/RMArchiv-QA-TEST-duplicate-612-'.$id.'.zip'), 'Synthetic bytes remain.');
    }
    $audit = DB::table('qa_duplicate_fixture_events')->where('action', 'cleaned')->orderBy('id')->first();
    $evidence = json_decode($audit->evidence, true, 512, JSON_THROW_ON_ERROR);
    requireFixture($evidence['phase'] === 'sql_committed' && count($evidence['reviews']) === 1
        && count($evidence['checks']) === 2 && count($evidence['files']) === 2
        && isset($evidence['files'][0]['identity']['ino'], $evidence['files'][1]['identity']['ino']), 'Removed evidence not preserved.');
    $completed = DB::table('qa_duplicate_fixture_events')->orderByDesc('id')->first();
    requireFixture($completed->action === 'cleaned'
        && json_decode($completed->evidence, true, 512, JSON_THROW_ON_ERROR)['phase'] === 'bytes_removed',
        'Physical cleanup completion not recorded.');
    requireFixture(Artisan::call('qa:duplicate-fixture', ['--cleanup' => true, '--force' => true]) === 0
        && DB::table('qa_duplicate_fixture_events')->count() === 3, 'Cleanup retry must be idempotent.');
    // Keep the disposable browser config until the post-cleanup UI proof removes it.
    echo "Isolated duplicate fixture cleaned: zero versions, receipts or reviews remain, audit retained.\n";
} else {
    throw new RuntimeException('Expected setup or cleanup.');
}
