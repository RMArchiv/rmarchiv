<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';
if (getenv('GITHUB_ACTIONS')!=='true' || getenv('APP_URL')!=='https://dev.rmarchiv.de:8443'
    || getenv('DB_HOST')!=='127.0.0.1' || getenv('DB_TEST_HOST')!=='127.0.0.1'
    || getenv('RMARCHIV_TEST_ISOLATED')!=='1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Only disposable CI may use the resume fixture.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;
use Tests\Support\EasyRpgResumeFixture;

function requireResume(bool $condition,string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
requireResume($app->environment('testing') && config('database.default')==='mysql'
    && config('session.isolated')===true && !config('oidc.enabled')
    && config('library.enabled')===true,'Unsafe or incomplete resume fixture environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $connection=config('database.connections.'.$name);
    requireResume($connection['host']==='127.0.0.1' && $connection['database']==='rmarchiv_test'
        && $connection['username']==='rmarchiv_test','Unsafe browser fixture database.');
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-resume-fixture.json';
$title='RMArchiv-QA-TEST EasyRPG resume 603';
$names=['games/RMArchiv-QA-TEST-resume-603-v1.zip','games/RMArchiv-QA-TEST-resume-603-v2.zip'];
$disk=Storage::disk('local');
$mode=$argv[1]??'';
function fixtureSnapshot(array $f): string
{
    return hash('sha256',json_encode(DB::table('games_savegames')->whereIn('gamefile_id',$f['files'])
        ->orderBy('id')->get()->all(),JSON_THROW_ON_ERROR));
}
if ($mode==='setup') {
    requireResume(!file_exists($path)&&!DB::table('games')->where('title',$title)->exists()
        && !$disk->exists($names[0])&&!$disk->exists($names[1]),'Existing resume fixture.');
    $members=EasyRpgResumeFixture::members();
    $f=DB::transaction(function () use ($title,$names,$members) {
        $accounts=[];
        foreach (['member','admin'] as $role) {
            $name='ci-resume-603-'.$role;
            requireResume(!DB::table('users')->where('name',$name)->exists(),'Existing resume account.');
            $actor=ArchiveFixtures::account($name,$role);
            DB::table('user_settings')->where('user_id',$actor->id)->update(['language'=>'']);
            $accounts[$role]=['id'=>$actor->id,'email'=>$name.'@example.invalid'];
        }
        $actor=\App\Models\User::findOrFail($accounts['member']['id']);
        $entry=ArchiveFixtures::game($actor);
        if (!DB::table('makers')->where('id',2)->exists()) {
            DB::table('makers')->insert(['id'=>2,'title'=>'QA RPG2000','short'=>'2k','website_url'=>'','user_id'=>$actor->id,'created_at'=>now(),'updated_at'=>now()]);
        }
        DB::table('games')->where('id',$entry['game'])->update(['title'=>$title,'maker_id'=>2]);
        DB::table('games_files')->where('id',$entry['file'])->update(['filename'=>$names[0],'release_version'=>'RMArchiv-QA-TEST 1']);
        $base=(array)DB::table('games_files')->where('id',$entry['file'])->first();
        unset($base['id']);
        $new=DB::table('games_files')->insertGetId(array_replace($base,['filename'=>$names[1],'release_version'=>'RMArchiv-QA-TEST 2','release_year'=>2001]));
        $files=[$entry['file'],$new];
        $mapMembers=[];
        foreach ($files as $file) {
            foreach (array_keys($members) as $member) {
                $lower=strtolower($member);
                $key=str_contains($member,'/')?preg_replace('/\.png$/','',$lower):'./'.$lower;
                $key=str_replace('/','\\/',$key);
                $id=DB::table('player_indexjson')->insertGetId(['gamefile_id'=>$file,'key'=>$key,'value'=>$key,'filename'=>$member]);
                if ($file===$files[0] && preg_match('/^Map000([123])\.lmu$/',$member,$m)) $mapMembers[(int)$m[1]]=$id;
            }
        }
        $saves=[];
        $hashes=[];
        foreach ($accounts as $role=>$account) {
            $actor=\App\Models\User::findOrFail($account['id']);
            app(\App\Services\PersonalLibrary::class)->save($actor,$entry['game'],['status'=>'playing','favorite'=>false,'note'=>null]);
            $map=$role==='member'?2:3;
            $payload=EasyRpgResumeFixture::save($map,'QA '.$role);
            $id=ArchiveFixtures::savegame($actor,$files[0],3);
            DB::table('games_savegames')->where('id',$id)->update(['save_data'=>$payload,'updated_at'=>'2020-02-01 10:00:00']);
            $saves[$role]=$id;
            $hashes[$role]=hash('sha256',base64_decode($payload,true));
        }
        $adminSecond=ArchiveFixtures::savegame(\App\Models\User::findOrFail($accounts['admin']['id']),$files[1],3);
        DB::table('games_savegames')->where('id',$adminSecond)->update(['save_data'=>EasyRpgResumeFixture::save(3,'QA admin second version'),'updated_at'=>'2019-01-01 10:00:00']);
        $bad=ArchiveFixtures::savegame(\App\Models\User::findOrFail($accounts['member']['id']),$files[0],4);
        DB::table('games_savegames')->where('id',$bad)->update(['save_data'=>EasyRpgResumeFixture::save(9999,'QA incompatible'),'updated_at'=>'2020-01-01 10:00:00']);
        return $entry+['files'=>$files,'accounts'=>$accounts,'password'=>'fixture-password-not-for-deployment',
            'mapMembers'=>$mapMembers,'saves'=>$saves,'saveHashes'=>$hashes,'bad'=>$bad,
            'trackingSaves'=>['member'=>$saves['member'],'admin'=>$adminSecond]];
    });
    $f['snapshot']=fixtureSnapshot($f);
    $previous=umask(0077);
    try {
        $fp=fopen($path,'xb');
        requireResume(is_resource($fp),'Cannot create resume manifest.');
        $json=json_encode($f,JSON_THROW_ON_ERROR);
        requireResume(fwrite($fp,$json)===strlen($json)&&fflush($fp),'Cannot write manifest.');
        fclose($fp);
    } finally {umask($previous);}
    foreach ($names as $i=>$filename) {
        $disk->makeDirectory('games');
        $zip=new ZipArchive();
        requireResume($zip->open($disk->path($filename),ZipArchive::CREATE|ZipArchive::EXCL)===true,'Cannot create synthetic ZIP.');
        foreach ($members as $member=>$bytes) {
            requireResume($zip->addFromString($member,$bytes),'Cannot add synthetic member.');
            $zip->setMtimeName($member,946684800);
        }
        requireResume($zip->close(),'Cannot finalize synthetic ZIP.');
        DB::table('games_files')->where('id',$f['files'][$i])->update(['filesize'=>$disk->size($filename)]);
    }
    echo "Isolated resume fixture ready: original LCF game, two versions, two accounts, distinct saves and incompatible map.\n";
} elseif ($mode==='tracking-empty' || $mode==='tracking-verify') {
    $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $rows=DB::table('play_sessions')->where('game_id',$f['game'])->orderBy('id')->get();
    if ($mode==='tracking-empty') {
        requireResume($rows->isEmpty(),'Disabled/unarmed player unexpectedly recorded time.');
        echo "Disabled EasyRPG tracking: zero fixture sessions PASS.\n";
    } else {
        $proof=json_decode(file_get_contents(rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-playtime-proof.json'),true,512,JSON_THROW_ON_ERROR);
        requireResume($rows->count()===count($proof) && count($proof)===3,'Unexpected fixture session count.');
        foreach ($proof as $expected) {
            $row=$rows->firstWhere('session_key',$expected['key']);
            requireResume($row && (int)$row->user_id===$f['accounts'][$expected['role']]['id']
                && (int)$row->gamefile_id===$f['files'][$expected['role']==='member'?0:1]
                && $row->state==='ended' && (int)$row->seconds===$expected['seconds']
                && (int)$row->last_sequence===$expected['sequence'],'Exact fixture session evidence mismatch.');
        }
        requireResume(hash_equals($f['snapshot'],fixtureSnapshot($f)),'Savegame mutation during tracking.');
        echo "Exact two-account/version play_sessions rows, confirmed seconds and terminal states PASS.\n";
    }
} elseif ($mode==='cleanup') {
    $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $game=(int)$f['game'];$files=array_map('intval',$f['files']);
    requireResume(count($files)===2 && count(array_unique($files))===2
        && DB::table('games')->where('id',$game)->where('title',$title)->exists(),'Exact game identity not confirmed.');
    foreach ($files as $i=>$file) requireResume(DB::table('games_files')->where('id',$file)->where('game_id',$game)
        ->where('filename',$names[$i])->exists(),'Exact version identity not confirmed.');
    $unchanged=hash_equals($f['snapshot'],fixtureSnapshot($f));
    $accounts=array_column($f['accounts'],'id');
    DB::transaction(function () use ($game,$files,$accounts) {
        DB::table('play_sessions')->where('game_id',$game)->whereIn('gamefile_id',$files)->whereIn('user_id',$accounts)->delete();
        requireResume(!DB::table('play_sessions')->where('game_id',$game)->exists(),'Unexpected foreign fixture session.');
        DB::table('games_savegames')->whereIn('gamefile_id',$files)->whereIn('user_id',$accounts)->delete();
        requireResume(!DB::table('games_savegames')->whereIn('gamefile_id',$files)->exists(),'Unexpected foreign fixture save.');
        DB::table('user_game_states')->where('game_id',$game)->whereIn('user_id',$accounts)->delete();
        DB::table('player_indexjson')->whereIn('gamefile_id',$files)->delete();
        DB::table('games_files')->where('game_id',$game)->whereIn('id',$files)->delete();
    });
    foreach ($names as $filename) requireResume(!$disk->exists($filename)||$disk->delete($filename),'Archive cleanup failed.');
    requireResume(!DB::table('games_savegames')->whereIn('gamefile_id',$files)->exists()
        && !DB::table('player_indexjson')->whereIn('gamefile_id',$files)->exists()
        && !DB::table('user_game_states')->where('game_id',$game)->exists()
        && !DB::table('games_files')->whereIn('id',$files)->exists()
        && !$disk->exists($names[0])&&!$disk->exists($names[1]),'Resume cleanup verification failed.');
    unlink($path);
    // Account/game shells remain only in the disposable service DB, destroyed at runner teardown.
    echo "Isolated resume cleanup PASS: saves, library entries, indexes, versions and archive bytes removed.\n";
    requireResume($unchanged,'Unexpected save mutation during resume.');
    echo "Isolated resume saves unchanged PASS.\n";
} else {
    throw new RuntimeException('Expected setup or cleanup.');
}
