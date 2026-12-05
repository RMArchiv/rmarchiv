<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';
if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
    || getenv('APP_URL')!=='https://dev.rmarchiv.de:8443' || getenv('DB_HOST')!=='127.0.0.1'
    || getenv('DB_TEST_HOST')!=='127.0.0.1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Only disposable CI may create community playtime fixtures.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Tests\Support\ArchiveFixtures;

if (!$app->environment('testing') || config('database.default')!=='mysql'
    || config('session.isolated')!==true || config('oidc.enabled')
    || config('playtime.community_public_enabled')!==false
    || config('playtime.community_aggregation_enabled')!==false
    || config('playtime.community_consent_enabled')!==false) {
    throw new RuntimeException('Unsafe community fixture environment.');
}
foreach (['mysql','tracker','testing'] as $name) {
    $connection=config('database.connections.'.$name);
    if ($connection['host']!=='127.0.0.1' || $connection['database']!=='rmarchiv_test'
        || $connection['username']!=='rmarchiv_test') {
        throw new RuntimeException('Unsafe community fixture database.');
    }
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-community-playtime-fixture.json';
if (file_exists($path) || DB::table('users')->where('name','like','ci-community-606-%')->exists()) {
    throw new RuntimeException('Existing community fixture.');
}
$fixture=DB::transaction(function () {
    $users=[];
    for ($i=0;$i<20;$i++) {
        $user=ArchiveFixtures::account('ci-community-606-'.$i);
        $users[]=$user;
        DB::table('playtime_community_consents')->insert([
            'user_id'=>$user->id,'enabled'=>true,'policy_version'=>1,'revision'=>1,'changed_at'=>now(),
        ]);
    }
    $games=[];
    foreach (['full'=>20,'small'=>19] as $kind=>$count) {
        $game=ArchiveFixtures::game($users[0]);
        DB::table('games')->where('id',$game['game'])->update(['title'=>'RMArchiv-QA-TEST community 606 '.$kind]);
        foreach (array_slice($users,0,$count) as $i=>$user) {
            DB::table('play_sessions')->insert([
                'user_id'=>$user->id,'game_id'=>$game['game'],'gamefile_id'=>$game['file'],
                'session_key'=>sprintf('00000000-0000-4000-8000-%012d',($kind==='full'?100:200)+$i),
                'state'=>'ended','seconds'=>1800,'last_sequence'=>1,'last_event'=>'end',
                'started_at_epoch'=>1700000000,'last_seen_epoch'=>1700001800,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        $games[$kind]=$game['game'];
    }
    return $games;
});
$old=umask(0077);
try {
    $fp=fopen($path,'xb');
    if (!is_resource($fp)) throw new RuntimeException('Cannot write fixture manifest.');
    $json=json_encode($fixture,JSON_THROW_ON_ERROR);
    if (fwrite($fp,$json)!==strlen($json) || !fflush($fp)) throw new RuntimeException('Cannot write fixture manifest.');
    fclose($fp);
} finally {umask($old);}
echo "Isolated community fixture ready: 20 and 19 synthetic participants.\n";
// This disposable service database is destroyed at runner teardown; no archive files are created.
