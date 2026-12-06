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

use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

if (!$app->environment('testing') || config('database.default') !== 'mysql'
    || !config('session.isolated') || config('oidc.enabled')) throw new RuntimeException('Unsafe browser fixture environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $connection=config('database.connections.'.$name);
    if ($connection['host'] !== '127.0.0.1' || $connection['database'] !== 'rmarchiv_test'
        || $connection['username'] !== 'rmarchiv_test') throw new RuntimeException('Unsafe fixture database.');
}
$owner=ArchiveFixtures::account('ci-qa-boundary-owner','owner');
$member=ArchiveFixtures::account('ci-qa-boundary-member');
DB::table('user_settings')->whereIn('user_id',[$owner->id,$member->id])->update(['language'=>'']);
$game=ArchiveFixtures::game($owner);
DB::table('games')->where('id',$game['game'])->update(['internal_qa'=>1,'title'=>'RMArchiv-QA-TEST browser boundary game']);
$list=DB::table('user_lists')->insertGetId(['user_id'=>$owner->id,'title'=>'RMArchiv-QA-TEST-browser boundary list','desc_md'=>'Synthetic','desc_html'=>'Synthetic','is_public'=>0,'created_at'=>now(),'updated_at'=>now()]);
DB::table('shoutbox')->insert(['user_id'=>$owner->id,'shout_md'=>'[RMArchiv-QA TEST DEV] browser boundary shout','shout_html'=>'[RMArchiv-QA TEST DEV] browser boundary shout','created_at'=>now()]);
DB::table('shoutbox')->insert(['user_id'=>$owner->id,'shout_md'=>'Ordinary CI boundary shout','shout_html'=>'Ordinary CI boundary shout','created_at'=>now()]);
// This is the final browser fixture on the disposable database, which CI destroys.
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-qa-boundaries.json';
$previous=umask(0077);
try {
    $fp=fopen($path,'xb');
    if (!is_resource($fp)) throw new RuntimeException('Cannot exclusively create fixture configuration.');
    $data=json_encode(['ownerId'=>$owner->id,'game'=>$game['game'],'list'=>$list,
        'owner'=>'ci-qa-boundary-owner@example.invalid','member'=>'ci-qa-boundary-member@example.invalid',
        'password'=>'fixture-password-not-for-deployment'],JSON_THROW_ON_ERROR);
    if (fwrite($fp,$data)!==strlen($data) || !fflush($fp)) throw new RuntimeException('Cannot write fixture configuration.');
    fclose($fp);
} finally { umask($previous); }
echo "Isolated QA boundaries fixture ready.\n";
