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
    // Second version models historical storage: a nested mixed-case root,
    // a duplicate logical asset key with two valid formats, and an inert
    // native extra. The existing last-ID selection must remain unchanged.
    $historicalMembers=EasyRpgResumeFixture::historicalMembers($members);
    $variants=[$members,$historicalMembers];
    $f=DB::transaction(function () use ($title,$names,$variants) {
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
        $historical=[];
        foreach ($files as $i=>$file) {
            foreach ($variants[$i] as $member=>$bytes) {
                $lower=strtolower($member);
                $key=str_contains($member,'/')?preg_replace('/\.(?:png|bmp)$/','',$lower):'./'.$lower;
                $key=str_replace('/','\\/',$key);
                $name=$i===1?'Historical Game/'.$member:$member;
                $value=$i===1?strtoupper(str_contains($member,'/')?$member:'./'.$member):$key;
                $id=DB::table('player_indexjson')->insertGetId(['gamefile_id'=>$file,'key'=>$key,'value'=>$value,'filename'=>$name]);
                if ($i===0 && preg_match('/^Map000([123])\.lmu$/',$member,$m)) $mapMembers[(int)$m[1]]=$id;
                if ($i===1 && in_array($member,['ChipSet/QA.bmp','ChipSet/QA.png','RPG_RT.exe'],true)) {
                    $historical[$member]=['id'=>$id,'sha256'=>hash('sha256',$bytes)];
                }
            }
        }
        $historical['indexSnapshot']=hash('sha256',json_encode(DB::table('player_indexjson')
            ->where('gamefile_id',$files[1])->orderBy('id')->get()->all(),JSON_THROW_ON_ERROR));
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
            'mapMembers'=>$mapMembers,'historical'=>$historical,'saves'=>$saves,'saveHashes'=>$hashes,'bad'=>$bad,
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
        foreach ($variants[$i] as $member=>$bytes) {
            $name=$i===1?'Historical Game/'.$member:$member;
            requireResume($zip->addFromString($name,$bytes),'Cannot add synthetic member.');
            $zip->setMtimeName($name,946684800);
        }
        requireResume($zip->close(),'Cannot finalize synthetic ZIP.');
        DB::table('games_files')->where('id',$f['files'][$i])->update(['filesize'=>$disk->size($filename)]);
    }
    $preview=app(\App\Services\PlayerIndexReconcile::class)->reconcile($f['files'][1],null,true,false,true);
    requireResume($preview['state']==='reconcile-ready' && $preview['collision_keys']===1
        && $preview['retained_collision_rows']===2 && $preview['retained_native']===1
        && $preview['insert_missing']===0 && $preview['update_values']>0,
        'Historical fixture does not match the existing read-only reconciliation contract.');
    requireResume(hash_equals($f['historical']['indexSnapshot'],hash('sha256',json_encode(DB::table('player_indexjson')
        ->where('gamefile_id',$f['files'][1])->orderBy('id')->get()->all(),JSON_THROW_ON_ERROR))),
        'Historical fixture preview changed index.');
    echo "Historical exact collision-set/native retention preview PASS, no apply.\n";
    $f['historical']['archiveSnapshot']=hash_file('sha256',$disk->path($names[1]));
    requireResume(is_string($f['historical']['archiveSnapshot']),'Cannot hash historical fixture.');
    $json=json_encode($f,JSON_THROW_ON_ERROR);
    requireResume(file_put_contents($path,$json,LOCK_EX)===strlen($json),'Cannot update isolated fixture manifest.');
    echo "Isolated resume fixture ready: original LCF game, baseline and historical index version, two accounts, distinct saves and incompatible map.\n";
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
            $credits=DB::table('play_session_credits')->where('session_id',$row->id)->orderBy('sequence')->get();
            $total=0;$previous=(int)$row->started_at_epoch;
            foreach ($credits as $credit) {
                requireResume((int)$credit->start_epoch>=$previous && (int)$credit->end_epoch<=(int)$row->last_seen_epoch
                    && (int)$credit->end_epoch>(int)$credit->start_epoch && (int)$credit->sequence<=(int)$row->last_sequence,
                    'Invalid actual credit interval.');
                $total+=(int)$credit->end_epoch-(int)$credit->start_epoch;
                $previous=(int)$credit->end_epoch;
            }
            requireResume($total===(int)$row->seconds,'Actual interval total differs from confirmed seconds.');
        }
        requireResume(hash_equals($f['snapshot'],fixtureSnapshot($f)),'Savegame mutation during tracking.');
        echo "Exact two-account/version play_sessions rows, confirmed seconds and terminal states PASS.\n";
        echo "Actual EasyRPG credited intervals match each session without overlap PASS.\n";
    }
} elseif ($mode==='year-setup') {
    // Additional data only after the actual runtime proof has been verified.
    // The existing exact fixture cleanup removes these synthetic rows too.
    $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    requireResume(config('playtime.enabled')===true && count($f['accounts'])===2,'Year fixture unavailable.');
    $service=app(\App\Services\PlaySessions::class);
    DB::transaction(function () use ($f,$service) {
        $member=\App\Models\User::findOrFail($f['accounts']['member']['id']);
        $admin=\App\Models\User::findOrFail($f['accounts']['admin']['id']);
        $exact=function ($actor,int $index,string $start,string $end) use ($f,$service) {
            $key=sprintf('00000000-0000-4000-8000-%012d',$index);
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse($start)->utc());
            $service->start($actor,$f['game'],$f['file'],$key);
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse($end)->utc());
            $service->event($actor,$key,1,'end');
        };
        try {
            $exact($member,601,'2024-12-31T23:59:55+01:00','2025-01-01T00:00:05+01:00');
            $exact($admin,602,'2025-01-01T00:01:00+01:00','2025-01-01T00:01:37+01:00');
        } finally {\Carbon\Carbon::setTestNow();}
        foreach ([
            [603,'2024-12-31T23:59:50+01:00','2025-01-01T00:00:10+01:00',9],
            [604,'2025-01-31T23:59:50+01:00','2025-02-01T00:00:10+01:00',7],
            [605,'2025-02-03T12:00:00+01:00','2025-02-03T12:00:20+01:00',11],
        ] as [$index,$start,$end,$seconds]) {
            DB::table('play_sessions')->insert([
                'user_id'=>$member->id,'game_id'=>$f['game'],'gamefile_id'=>$f['file'],
                'session_key'=>sprintf('00000000-0000-4000-8000-%012d',$index),'state'=>'ended',
                'seconds'=>$seconds,'last_sequence'=>1,'last_event'=>'end',
                'started_at_epoch'=>\Carbon\Carbon::parse($start)->timestamp,
                'last_seen_epoch'=>\Carbon\Carbon::parse($end)->timestamp,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
    });
    echo "Isolated Berlin year fixture ready: exact intervals and incomplete legacy time.\n";
} elseif ($mode==='playtime-expected') {
    // The private overview sees every automatic session for the game, not only
    // the three EasyRPG receipts. Include the five exact year-review sessions
    // and both actual legacy-player receipts as well.
    $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $runtime=json_decode(file_get_contents(rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-playtime-proof.json'),true,512,JSON_THROW_ON_ERROR);
    $legacy=json_decode(file_get_contents(rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-legacy-proof.json'),true,512,JSON_THROW_ON_ERROR);
    requireResume(count($runtime)===3 && count($legacy)===2,'Incomplete runtime or legacy proof for private overview.');
    $expected=[];
    $add=function (string $key,string $role,int $file,int $seconds,int $sequence) use (&$expected,$f): void {
        requireResume(in_array($role,['member','admin'],true) && $seconds>0 && $sequence>0,'Invalid expected overview session.');
        requireResume(!isset($expected[$key]),'Duplicate expected overview session key.');
        $expected[$key]=['role'=>$role,'user_id'=>(int)$f['accounts'][$role]['id'],
            'gamefile_id'=>$file,'seconds'=>$seconds,'sequence'=>$sequence];
    };
    foreach ($runtime as $entry) {
        requireResume(isset($entry['role'],$entry['key'],$entry['seconds'],$entry['sequence']),'Incomplete EasyRPG proof row.');
        $file=(int)$f['files'][$entry['role']==='member'?0:1];
        $add((string)$entry['key'],(string)$entry['role'],$file,(int)$entry['seconds'],(int)$entry['sequence']);
    }
    foreach ([
        [601,'member',10],[602,'admin',37],[603,'member',9],[604,'member',7],[605,'member',11],
    ] as [$index,$role,$seconds]) {
        $add(sprintf('00000000-0000-4000-8000-%012d',$index),$role,(int)$f['file'],$seconds,1);
    }
    foreach ($legacy as $entry) {
        requireResume(isset($entry['role'],$entry['key'],$entry['seconds'],$entry['sequence']),'Incomplete legacy proof row.');
        $add((string)$entry['key'],(string)$entry['role'],(int)$f['file'],(int)$entry['seconds'],(int)$entry['sequence']);
    }
    requireResume(count($expected)===10,'Expected exactly ten independent automatic sessions.');
    $rows=DB::table('play_sessions')->where('game_id',$f['game'])->get();
    requireResume($rows->count()===count($expected),'Unexpected extra or missing automatic sessions in overview fixture.');
    $totals=['member'=>0,'admin'=>0];
    $fileTotals=['member'=>[],'admin'=>[]];
    foreach ($expected as $key=>$wanted) {
        $row=$rows->firstWhere('session_key',$key);
        requireResume($row && (int)$row->user_id===$wanted['user_id']
            && (int)$row->game_id===(int)$f['game'] && (int)$row->gamefile_id===$wanted['gamefile_id']
            && $row->state==='ended' && (int)$row->seconds===$wanted['seconds']
            && (int)$row->last_sequence===$wanted['sequence'] && $row->last_event==='end',
            'Exact private overview session evidence mismatch for '.$key.'.');
        $totals[$wanted['role']]+=$wanted['seconds'];
        $fileTotals[$wanted['role']][$wanted['gamefile_id']]=($fileTotals[$wanted['role']][$wanted['gamefile_id']]??0)+$wanted['seconds'];
    }
    foreach ($fileTotals as &$roleFiles) ksort($roleFiles,SORT_NUMERIC);
    unset($roleFiles);
    $expectedPath=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-playtime-overview-expected.json';
    $previous=umask(0077);
    try {
        $fp=fopen($expectedPath,'xb');
        requireResume(is_resource($fp),'Cannot create exact overview totals manifest.');
        $json=json_encode(['game'=>(int)$f['game'],'accounts'=>$totals,'files'=>$fileTotals,'sessions'=>count($expected)],JSON_THROW_ON_ERROR);
        requireResume(fwrite($fp,$json)===strlen($json)&&fflush($fp),'Cannot write exact overview totals manifest.');
        fclose($fp);
    } finally {umask($previous);}
    echo "Private overview fixture: all ten exact EasyRPG, year-review and legacy sessions verified; per-account automatic totals PASS.\n";
} elseif ($mode==='legacy-verify') {
    $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    requireResume(hash_equals($f['historical']['archiveSnapshot'],hash_file('sha256',$disk->path($names[1]))),'Historical fixture original changed.');
    requireResume(hash_equals($f['historical']['indexSnapshot'],hash('sha256',json_encode(DB::table('player_indexjson')
        ->where('gamefile_id',$f['files'][1])->orderBy('id')->get()->all(),JSON_THROW_ON_ERROR))),'Historical fixture index IDs or metadata changed.');
    echo "Historical nested archive and duplicate-key index snapshot unchanged PASS.\n";
    $proof=json_decode(file_get_contents(rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-legacy-proof.json'),true,512,JSON_THROW_ON_ERROR);
    requireResume(count($proof)===2 && array_column($proof,'role')===['member','admin'],'Expected two actual legacy receipts.');
    DB::transaction(function () use ($f,$proof) {
        foreach ($proof as $entry) {
            $actor=$f['accounts'][$entry['role']]['id'];
            $save=DB::table('games_savegames')->where('id',$entry['id'])->where('user_id',$actor)
                ->where('gamefile_id',$f['file'])->where('slot_id',1)->first();
            requireResume($save && hash_equals($entry['hash'],hash('sha256',base64_decode($save->save_data,true))),'Actual uploaded bytes mismatch.');
            $session=DB::table('play_sessions')->where('user_id',$actor)->where('gamefile_id',$f['file'])
                ->where('game_id',$f['game'])->where('session_key',$entry['key'])->first();
            requireResume($session && $session->state==='ended' && (int)$session->seconds===$entry['seconds']
                && (int)$session->last_sequence===$entry['sequence'] && $entry['seconds']>=14,'Actual legacy time receipt mismatch.');
            $sum=DB::table('play_session_credits')->where('session_id',$session->id)->selectRaw('SUM(end_epoch-start_epoch) AS total')->first();
            requireResume((int)$sum->total===$entry['seconds'],'Legacy credit interval mismatch.');
            requireResume(DB::table('games_savegames')->where('id',$save->id)->where('user_id',$actor)->delete()===1,'Exact synthetic slot cleanup failed.');
        }
        requireResume(hash_equals($f['snapshot'],fixtureSnapshot($f)),'Original fixture saves changed.');
    });
    echo "Legacy actual save bytes and two terminal time receipts PASS. Exact uploaded-slot cleanup PASS.\n";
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
        $sessions=DB::table('play_sessions')->where('game_id',$game)->whereIn('gamefile_id',$files)->whereIn('user_id',$accounts);
        $ids=(clone $sessions)->pluck('id');
        $sessions->delete();
        requireResume(!DB::table('play_sessions')->where('game_id',$game)->exists(),'Unexpected foreign fixture session.');
        requireResume(!DB::table('play_session_credits')->whereIn('session_id',$ids)->exists(),'Fixture credit cascade failed.');
        DB::table('games_savegames')->whereIn('gamefile_id',$files)->whereIn('user_id',$accounts)->delete();
        requireResume(!DB::table('games_savegames')->whereIn('gamefile_id',$files)->exists(),'Unexpected foreign fixture save.');
        DB::table('user_manual_playtimes')->where('game_id',$game)->whereIn('user_id',$accounts)->delete();
        requireResume(!DB::table('user_manual_playtimes')->where('game_id',$game)->whereIn('user_id',$accounts)->exists(),
            'Manual playtime fixture cleanup failed.');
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
