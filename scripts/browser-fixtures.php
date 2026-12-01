<?php

declare(strict_types=1);

// Never run this fixture bootstrap in the deployed webroot.
require dirname(__DIR__).'/tests/bootstrap.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

if (getenv('APP_URL') !== 'http://rmarchiv-test-web:8000'
    || getenv('DB_HOST') !== 'rmarchiv-test-db'
    || getenv('DB_TEST_HOST') !== 'rmarchiv-test-db') {
    throw new RuntimeException('Browser fixtures require the internal Docker test network.');
}

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (!$app->environment('testing') || config('database.default') !== 'mysql') {
    throw new RuntimeException('Unsafe browser fixture environment.');
}
foreach (['mysql', 'tracker', 'testing'] as $name) {
    $connection = config('database.connections.'.$name);
    if ($connection['host'] !== 'rmarchiv-test-db' || $connection['database'] !== 'rmarchiv_test'
        || $connection['username'] !== 'rmarchiv_test') {
        throw new RuntimeException('Unsafe browser fixture connection.');
    }
}
if (DB::getSchemaBuilder()->hasTable('users') && DB::table('users')->exists()) {
    throw new RuntimeException('Browser fixture database must be empty.');
}

$app->make(Kernel::class)->call('migrate', ['--force' => true]);
$roles = [];
foreach (['user', 'other', 'moderator', 'admin', 'owner', 'banned'] as $name) {
    $role = $name === 'other' ? 'user' : $name;
    $roles[$name] = ArchiveFixtures::account('browser-'.$name, $role, $name === 'banned');
}
foreach (['user' => ['login', 'create-games'], 'moderator' => ['login', 'admin-games', 'create-games'], 'admin' => ['login', 'admin-user', 'admin-games', 'create-games'], 'owner' => ['login', 'admin-user', 'admin-games', 'create-games'], 'banned' => ['login']] as $role => $permissions) {
    foreach ($permissions as $permission) {
        $permissionId = DB::table('user_permissions')->where('name', $permission)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name' => $permission, 'display_name' => $permission, 'description' => 'Browser fixture']);
        DB::table('user_permission_role')->insertOrIgnore(['role_id' => DB::table('user_roles')->where('name', $role)->value('id'), 'permission_id' => $permissionId]);
    }
}
$game = ArchiveFixtures::game($roles['user']);
$forbidden = ArchiveFixtures::game($roles['user'], false, true);
$list = DB::table('user_lists')->insertGetId(['user_id' => $roles['user']->id, 'title' => 'Browser fixture list', 'desc_md' => 'Browser fixture description', 'desc_html' => '<p>Browser fixture description</p>', 'created_at' => now(), 'updated_at' => now()]);
$report = ArchiveFixtures::report($roles['user'], $game['game']);
$save = ArchiveFixtures::savegame($roles['user'], $game['file']);
$archive = 'games/browser-fixture.zip';
Storage::disk('local')->put($archive, "browser-test-archive\n");
DB::table('games_files')->where('id', $game['file'])->update(['filename' => $archive, 'filesize' => strlen("browser-test-archive\n")]);
DB::table('games_files')->where('id', $forbidden['file'])->update(['filename' => $archive]);
echo json_encode(['users' => array_map(fn ($user) => $user->id, $roles), 'game' => $game, 'forbidden' => $forbidden, 'list' => $list, 'report' => $report, 'save' => $save], JSON_THROW_ON_ERROR).PHP_EOL;
