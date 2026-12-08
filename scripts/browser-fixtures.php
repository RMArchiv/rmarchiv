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
foreach (['user' => ['login', 'create-games'], 'moderator' => ['login', 'admin-games', 'create-games', 'admin-board', 'mod-threads'], 'admin' => ['login', 'admin-user', 'admin-games', 'create-games', 'approve-news'], 'owner' => ['login', 'admin-user', 'admin-games', 'create-games'], 'banned' => ['login']] as $role => $permissions) {
    foreach ($permissions as $permission) {
        $permissionId = DB::table('user_permissions')->where('name', $permission)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name' => $permission, 'display_name' => $permission, 'description' => 'Browser fixture']);
        DB::table('user_permission_role')->insertOrIgnore(['role_id' => DB::table('user_roles')->where('name', $role)->value('id'), 'permission_id' => $permissionId]);
    }
}
// Separate isolated machine account. The browser obtains its credential
// from the actual profile, never from fixture stdout or command arguments.
$machine=ArchiveFixtures::account('browser-backup','user');
DB::table('permission_user')->insert([
    'user_id'=>$machine->id,'user_type'=>\App\Models\User::class,
    'permission_id'=>app(\App\Services\BackupPermission::class)->id(),
]);
// Real form publication triggers the existing Obyx listener.
DB::table('obyx')->insert(['reason'=>'gamefile-add', 'value'=>1, 'reason_visible'=>'Synthetic fixture']);
$game = ArchiveFixtures::game($roles['user']);
$forbidden = ArchiveFixtures::game($roles['user'], false, true);
$list = DB::table('user_lists')->insertGetId(['user_id' => $roles['user']->id, 'title' => 'Browser fixture list', 'desc_md' => 'Browser fixture description', 'desc_html' => '<p>Browser fixture description</p>', 'created_at' => now(), 'updated_at' => now()]);
$report = ArchiveFixtures::report($roles['user'], $game['game']);
$save = ArchiveFixtures::savegame($roles['user'], $game['file']);
$role = DB::table('user_roles')->where('name', 'user')->value('id');
$permission = DB::table('user_permissions')->insertGetId(['name' => 'browser-fixture-removable']);
DB::table('user_permission_role')->insert(['role_id' => $role, 'permission_id' => $permission]);
$cat = DB::table('board_cats')->insertGetId(['order' => 1, 'title' => 'Fixture category', 'desc' => 'Fixture', 'last_user_id' => $roles['user']->id, 'last_created_at' => now(), 'created_at' => now()]);
$thread = DB::table('board_threads')->insertGetId(['cat_id' => $cat, 'user_id' => $roles['user']->id, 'title' => 'Fixture thread', 'closed' => 0, 'pinned' => 0, 'last_user_id' => $roles['user']->id, 'last_created_at' => now(), 'created_at' => now()]);
DB::table('board_posts')->insert(['cat_id' => $cat, 'thread_id' => $thread, 'user_id' => $roles['user']->id, 'content_md' => 'Fixture initial post', 'content_html' => '<p>Fixture initial post</p>', 'created_at' => now()]);
$news = DB::table('news')->insertGetId(['title' => 'Fixture news', 'news_md' => 'Fixture news body', 'news_html' => '<p>Fixture news body</p>', 'news_category' => 'General', 'user_id' => $roles['user']->id, 'approved' => 0]);
$tag = DB::table('tags')->insertGetId(['title' => 'Fixture browser tag']);
DB::table('tag_relations')->insert(['tag_id' => $tag, 'content_id' => $game['game'], 'content_type' => 'game']);
$creditType = DB::table('user_credit_types')->insertGetId(['title' => 'Fixture browser credit']);
$credit = DB::table('user_credits')->insertGetId(['user_id' => $roles['user']->id, 'game_id' => $game['game'], 'credit_type_id' => $creditType]);
$logo = DB::table('logos')->insertGetId(['title' => 'Fixture browser logo', 'extension' => 'image/png', 'filename' => 'logos/browser-fixture.png', 'user_id' => $roles['user']->id]);
$archive = 'games/browser-fixture.zip';
Storage::disk('local')->put($archive, "browser-test-archive\n");
DB::table('games_files')->where('id', $game['file'])->update(['filename' => $archive, 'filesize' => strlen("browser-test-archive\n")]);
DB::table('games_files')->where('id', $forbidden['file'])->update(['filename' => $archive]);
$image = imagecreatetruecolor(16, 16);
ob_start();
imagepng($image);
$png = ob_get_clean();
Storage::disk('local')->put('resources/browser-fixture.png', $png);
Storage::disk('local')->put('resources/browser-fixture.zip', "synthetic resource archive\n");
$resource = [];
foreach (['image' => 'png', 'archive' => 'zip'] as $type => $extension) {
    $resource[$type] = DB::table('resources')->insertGetId([
        'type' => 'gfx', 'cat' => 'charset', 'user_id' => $roles['user']->id,
        'title' => 'Browser fixture '.$type, 'desc_md' => 'Synthetic resource',
        'desc_html' => '<p>Synthetic resource</p>', 'content_type' => $type,
        'content_path' => 'resources/browser-fixture.'.$extension,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

$mv = ArchiveFixtures::game($roles['user']);
$mvPath = 'games/browser-mv-fixture.zip';
$zip = new ZipArchive();
if ($zip->open(Storage::disk('local')->path($mvPath), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    throw new RuntimeException('Unable to build synthetic MV fixture.');
}
$zip->addFromString('www/index.html', '<!doctype html><html><head><link rel="stylesheet" href="css/fixture.css"></head><body><p id="fixture-state">loading</p><p id="fixture-save"></p><button id="fixture-save-button">Save</button><script src="js/engine.js"></script></body></html>');
$zip->addFromString('www/css/fixture.css', '#fixture-state { color: rgb(0, 100, 0); }');
$zip->addFromString('www/data/fixture.json', '{"value":"synthetic"}');
$zip->addFromString('www/js/engine.js', <<<'JS'
window.StorageManager = {};
window.LZString = {compressToBase64: btoa, decompressFromBase64: atob};
window.DataManager = {
    makeSavefileInfo: () => ({title:'Synthetic fixture'}),
    saveGlobalInfo: value => StorageManager.saveToWebStorage(0, JSON.stringify(value)),
};
window.onload = async () => {
    const checks = {};
    for (const [key, fn] of Object.entries({
        parent: () => window.parent.document.body,
        cookie: () => document.cookie,
        storage: () => localStorage.length,
    })) {
        try { fn(); checks[key] = 'accessible'; } catch (_) { checks[key] = 'blocked'; }
    }
    try { await fetch('/user_settings'); checks.network = 'accessible'; } catch (_) { checks.network = 'blocked'; }
    const asset = await (await fetch('data/fixture.json')).json();
    document.getElementById('fixture-state').textContent = JSON.stringify({checks, asset});
    document.getElementById('fixture-save').textContent = StorageManager.loadFromWebStorage(2) || 'empty';
    document.getElementById('fixture-save-button').addEventListener('click', () => {
        StorageManager.backup(2);
        StorageManager.saveToWebStorage(2, '{"fixture":"new save"}');
        document.getElementById('fixture-save').textContent = StorageManager.loadFromWebStorage(2);
    });
};
JS);
if (!$zip->close()) {
    throw new RuntimeException('Unable to close synthetic MV fixture.');
}
DB::table('games_files')->where('id', $mv['file'])->update(['filename'=>$mvPath]);
DB::table('player_indexjson')->insert(['gamefile_id'=>$mv['file'], 'key'=>'mv', 'value'=>'www/', 'filename'=>null]);
$uploadBytes = ArchiveFixtures::zipBytes('synthetic browser upload');
echo json_encode(['upload' => ['bytes'=>base64_encode($uploadBytes)], 'mv' => $mv, 'resources' => $resource, 'users' => array_map(fn ($user) => $user->id, $roles), 'game' => $game, 'forbidden' => $forbidden, 'list' => $list, 'report' => $report, 'save' => $save, 'role' => $role, 'permission' => $permission, 'cat' => $cat, 'thread' => $thread, 'news' => $news, 'tag' => $tag, 'credit' => $credit, 'logo' => $logo], JSON_THROW_ON_ERROR).PHP_EOL;
