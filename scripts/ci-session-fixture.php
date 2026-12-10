<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('APP_URL') !== 'https://dev.rmarchiv.de:8443'
    || getenv('DB_HOST') !== '127.0.0.1' || getenv('DB_TEST_HOST') !== '127.0.0.1') {
    throw new RuntimeException('Only the disposable CI browser environment is permitted.');
}

$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$checks = [
    'testing' => $app->environment('testing'),
    'mysql' => config('database.default') === 'mysql',
    'isolatedSession' => config('session.isolated') === true,
    'databaseSession' => config('session.driver') === 'database',
    'oidcDisabled' => !config('oidc.enabled'),
    'mailArray' => config('mail.default') === 'array',
    'sharedCache' => config('cache.default') === 'file',
];
if (in_array(false, $checks, true)) {
    fwrite(STDERR, 'Unsafe browser fixture environment: '.json_encode($checks).PHP_EOL);
    exit(1);
}
foreach (['mysql', 'tracker', 'testing'] as $name) {
    $connection = config('database.connections.'.$name);
    if ($connection['host'] !== '127.0.0.1' || $connection['database'] !== 'rmarchiv_test'
        || $connection['username'] !== 'rmarchiv_test') {
        fwrite(STDERR, 'Unsafe browser fixture database.'.PHP_EOL);
        exit(1);
    }
}
if (!\Illuminate\Support\Facades\Schema::hasTable('users')
    || \Illuminate\Support\Facades\DB::table('users')->exists()) {
    fwrite(STDERR, 'Expected migrated empty CI fixture database.'.PHP_EOL);
    exit(1);
}

$account = \Tests\Support\ArchiveFixtures::account('ci-browser-session');
\Tests\Support\ArchiveFixtures::account('ci-browser-recipient');
\Tests\Support\ArchiveFixtures::account('ci-browser-editor', 'ci-content-editor');
$role = \DB::table('user_roles')->where('name', 'ci-content-editor')->value('id');
foreach (['create-games', 'admin-user', 'create-game-comments', 'create-faq', 'create-shoutbox', 'admin-cdc', 'admin-comments', 'create-game-screenshots'] as $permission) {
    $id = \DB::table('user_permissions')->where('name', $permission)->value('id')
        ?: \DB::table('user_permissions')->insertGetId(['name' => $permission]);
    \DB::table('user_permission_role')->insertOrIgnore(['role_id' => $role, 'permission_id' => $id]);
}
$permissionsOwner = \Tests\Support\ArchiveFixtures::account('ci-permissions-owner', 'owner');
$ownerRole = \DB::table('user_roles')->where('name','owner')->value('id');
\DB::table('user_permission_role')->insertOrIgnore(['role_id'=>$ownerRole,'permission_id'=>\DB::table('user_permissions')->where('name','admin-user')->value('id')]);
foreach(['admin-board','create-threads','create-posts','mod-threads'] as $name){
    $id=\DB::table('user_permissions')->where('name',$name)->value('id') ?: \DB::table('user_permissions')->insertGetId(['name'=>$name]);
    \DB::table('user_permission_role')->insertOrIgnore(['role_id'=>$ownerRole,'permission_id'=>$id]);
}
$reactionReader = \Tests\Support\ArchiveFixtures::account('ci-forum-reaction-reader', 'ci-forum-reaction-reader');
$reactionRole = \DB::table('user_roles')->where('name','ci-forum-reaction-reader')->value('id');
\DB::table('user_permission_role')->insertOrIgnore(['role_id'=>$reactionRole,'permission_id'=>\DB::table('user_permissions')->where('name','create-posts')->value('id')]);
$forumCat=\DB::table('board_cats')->insertGetId(['id'=>90,'order'=>1,'title'=>'CI poll category','desc'=>'Synthetic category','last_user_id'=>$permissionsOwner->id,'last_created_at'=>now(),'created_at'=>now()]);
$forumThread=\DB::table('board_threads')->insertGetId(['cat_id'=>$forumCat,'user_id'=>$permissionsOwner->id,'title'=>'CI poll topic','closed'=>0,'pinned'=>0,'last_user_id'=>$permissionsOwner->id,'last_created_at'=>now(),'created_at'=>now()]);
\DB::table('board_posts')->insert(['cat_id'=>$forumCat,'thread_id'=>$forumThread,'user_id'=>$permissionsOwner->id,'content_md'=>'Synthetic poll topic','content_html'=>'<p>Synthetic poll topic</p>','created_at'=>now()]);
// Separate multipage thread so the existing poll and quote fixture is unchanged.
$permalinkThread=\DB::table('board_threads')->insertGetId(['cat_id'=>$forumCat,'user_id'=>$permissionsOwner->id,'title'=>'CI permalink fixture','closed'=>0,'pinned'=>0,'last_user_id'=>$permissionsOwner->id,'last_created_at'=>now(),'created_at'=>now()]);
for($i=1;$i<=26;$i++){
    \DB::table('board_posts')->insert(['cat_id'=>$forumCat,'thread_id'=>$permalinkThread,'user_id'=>$permissionsOwner->id,'content_md'=>'CI permalink post '.$i,'content_html'=>'<p>CI permalink post '.$i.'</p>','created_at'=>now()]);
}
// Independent moderation fixture, never mutate the poll/permalink thread.
$moderationFixture = \Tests\Support\ArchiveFixtures::forumThread($permissionsOwner, 2, now()->toDateTimeString());
\DB::table('board_cats')->where('id',$moderationFixture['cat'])->update(['title'=>'CI moderation category']);
\DB::table('board_threads')->where('id',$moderationFixture['thread'])->update(['title'=>'CI moderation topic']);
$logoAdmin = \Tests\Support\ArchiveFixtures::account('ci-logo-admin', 'ci-logo-admin');
$logoRole = \DB::table('user_roles')->where('name', 'ci-logo-admin')->value('id');
$logoPermission = \DB::table('user_permissions')->where('name','admin-games')->value('id')
    ?: \DB::table('user_permissions')->insertGetId(['name'=>'admin-games']);
\DB::table('user_permission_role')->insertOrIgnore(['role_id'=>$logoRole,'permission_id'=>$logoPermission]);
// Synthetic reward definitions for real contribution POSTs in this isolated browser.
foreach (['shoutbox', 'resource-add', 'logo-add', 'logo-vote', 'post-add'] as $reason) {
    \DB::table('obyx')->insert(['value'=>1, 'reason'=>$reason, 'reason_visible'=>'CI synthetic reward']);
}
\DB::table('developer')->insert([
    'name'=>'CI existing developer', 'short'=>'', 'website_url'=>'', 'user_id'=>$account->id,
    'created_at'=>now(), 'updated_at'=>now(),
]);
\DB::table('user_credit_types')->insert(['title'=>'CI contributor']);
$publicGame = \Tests\Support\ArchiveFixtures::game($account);
$noteReport = \Tests\Support\ArchiveFixtures::report($account,$publicGame['game']);
\DB::table('user_reports')->where('id',$noteReport)->update(['reason'=>'CI game moderation note fixture']);
\DB::table('game_aliases')->insert(['game_id'=>$publicGame['game'],'name'=>'CI historical alternate title','published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
\DB::table('game_aliases')->insert(['game_id'=>$publicGame['game'],'name'=>'CI unpublished alternate title','published_at'=>null,'created_at'=>now(),'updated_at'=>now()]);
// Competing fuzzy ranking rows are created only after the other CI browser fixtures finish.
$genreRoot = \DB::table('tags')->insertGetId(['title'=>'genre']);
$genreBranch = \DB::table('tags')->insertGetId(['title'=>'CI genre fixture','parent_id'=>$genreRoot]);
$publicTag = \DB::table('tags')->insertGetId(['title'=>'CI discovery tag','parent_id'=>$genreBranch]);
\DB::table('tag_relations')->insert(['tag_id'=>$publicTag,'content_type'=>'game','content_id'=>$publicGame['game']]);
\DB::table('activity_log')->insert([
    'subject_type'=>\App\Models\Game::class,'subject_id'=>$publicGame['game'],
    'description'=>'updated','causer_type'=>\App\Models\User::class,'causer_id'=>$account->id,
    'properties'=>json_encode(['old'=>['title'=>'CI history old private value'],'attributes'=>['title'=>'CI history new private value']]),
    'created_at'=>now(),'updated_at'=>now(),
]);
\Tests\Support\ArchiveFixtures::savegame($account,$publicGame['file'],1);
$restrictedPreview = \Tests\Support\ArchiveFixtures::game($account, true);
// Public and restricted historical tokens inside the first page of the multipage fixture.
$previewPost = \DB::table('board_posts')->where('thread_id',$permalinkThread)->orderBy('id')->value('id');
\DB::table('board_posts')->where('id',$previewPost)->update([
    'content_md'=>'Before :'.$publicGame['game'].': after. :'.$restrictedPreview['game'].':',
]);
$comment = \DB::table('comments')->insertGetId([
    'user_id'=>$account->id, 'content_id'=>$publicGame['game'], 'content_type'=>'game',
    'comment_md'=>'Synthetic reported comment', 'comment_html'=>'<p>Synthetic reported comment</p>',
    'vote_up'=>0, 'vote_down'=>0, 'deleted'=>0, 'delete_reason'=>'', 'created_at'=>now(),
]);
\DB::table('user_reports')->insert([
    'user_id'=>$account->id, 'content_id'=>$comment, 'content_type'=>'comment',
    'reason'=>'CI moderation fixture', 'closed'=>0, 'closed_at'=>now(), 'created_at'=>now(), 'updated_at'=>now(),
]);
// Only the guarded, disposable browser fixture can issue this synthetic code.
\DB::table('user_roles')->insertOrIgnore(['name'=>'user','display_name'=>'User','description'=>'Synthetic signup role','created_at'=>now(),'updated_at'=>now()]);
$inviteFile = rtrim((string) getenv('RUNNER_TEMP'), '/').'/rm-assisted-fixture.code';
if (!getenv('RUNNER_TEMP') || file_exists($inviteFile)) {
    throw new RuntimeException('Invalid disposable fixture code path.');
}
$invite = $app->make(\App\Services\RegistrationInvitation::class)->issue('ci-assisted-signup@example.invalid');
$previousUmask = umask(0077);
try {
    if (file_put_contents($inviteFile, $invite, LOCK_EX) !== 64) {
        throw new RuntimeException('Could not write disposable fixture code.');
    }
} finally {
    umask($previousUmask);
}
// Silent generated PCM fixture, only in the guarded isolated CI environment.
$audioSamples=str_repeat("\x80",8000*31);
$audioBytes='RIFF'.pack('V',36+strlen($audioSamples)).'WAVEfmt '.pack('VvvVVvv',16,1,1,8000,8000,1,8)
    .'data'.pack('V',strlen($audioSamples)).$audioSamples;
if (!\Illuminate\Support\Facades\Storage::disk('local')->put('resources/ci-bounded-preview.wav',$audioBytes)) {
    throw new RuntimeException('Cannot write isolated audio fixture.');
}
\DB::table('resources')->insert([
    'type'=>'sfx','cat'=>'music','user_id'=>$account->id,'title'=>'Synthetic PCM preview sample',
    'desc_md'=>'','desc_html'=>'','content_type'=>'audio','content_path'=>'resources/ci-bounded-preview.wav',
    'created_at'=>now(),'updated_at'=>now(),
]);
// Plain synthetic source, only inside this guarded disposable fixture.
$sourceBytes="const example = '<script id=\"ci-source-marker\">void 0</script>';\nreturn example;\n";
if (!\Illuminate\Support\Facades\Storage::disk('local')->put('resources/ci-inert-source.js',$sourceBytes)) {
    throw new RuntimeException('Cannot write isolated source fixture.');
}
\DB::table('resources')->insert([
    'type'=>'scripts','cat'=>'fixture','user_id'=>$account->id,'title'=>'Synthetic inert source sample',
    'desc_md'=>'','desc_html'=>'','content_type'=>'archive','content_path'=>'resources/ci-inert-source.js',
    'created_at'=>now(),'updated_at'=>now(),
]);
echo "Isolated browser fixture ready\n";
