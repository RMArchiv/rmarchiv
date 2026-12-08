<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
    || getenv('APP_URL')!=='https://dev.rmarchiv.de:8443' || getenv('DB_HOST')!=='127.0.0.1'
    || getenv('DB_TEST_HOST')!=='127.0.0.1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Only disposable CI may use this lifecycle fixture.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

function lifecycleCheck(bool $valid): void
{
    if (!$valid) throw new RuntimeException('Isolated archive lifecycle assertion failed.');
}
function lifecycleSnapshot(array $f): string
{
    $ids=array_values($f['files']);
    $rows=DB::table('games_files')->whereIn('id',$ids)->orderBy('id')->get()->map(function ($r) {
        $r=(array)$r;
        unset($r['updated_at'],$r['deleted_at'],$r['downloadcount']);
        return $r;
    })->all();
    return hash('sha256',json_encode([
        $rows,
        DB::table('games_savegames')->whereIn('gamefile_id',$ids)->orderBy('id')->get()->all(),
        DB::table('player_indexjson')->whereIn('gamefile_id',$ids)->orderBy('id')->get()->all(),
        DB::table('player_file_gamefile_rel')->whereIn('gamefile_id',$ids)->orderBy('id')->get()->all(),
    ],JSON_THROW_ON_ERROR));
}

try {
    lifecycleCheck($app->environment('testing') && config('database.default')==='mysql'
        && config('session.isolated')===true && !config('oidc.enabled') && config('mail.default')==='array');
    foreach (['mysql','tracker','testing'] as $name) {
        $c=config('database.connections.'.$name);
        lifecycleCheck($c['host']==='127.0.0.1' && $c['database']==='rmarchiv_test' && $c['username']==='rmarchiv_test');
    }
    $path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-archive-lifecycle.json';
    $disk=Storage::disk('local');
    $mode=$argv[1]??'';
    $title='RMArchiv-QA-TEST archive lifecycle 462';
    $names=['active'=>'games/RMArchiv-QA-TEST-462-active.zip','blocked'=>'games/RMArchiv-QA-TEST-462-blocked.zip',
        'missing'=>'games/RMArchiv-QA-TEST-462-missing.zip'];
    if ($mode==='setup') {
        lifecycleCheck(!file_exists($path) && !DB::table('games')->where('title',$title)->exists()
            && !DB::table('games_files')->whereIn('filename',array_values($names))->exists());
        foreach ($names as $name) lifecycleCheck(!$disk->exists($name) && !is_link($disk->path($name)));
        $admin=ArchiveFixtures::account('ci-archive-lifecycle-admin','ci-archive-lifecycle-admin');
        $member=ArchiveFixtures::account('ci-archive-lifecycle-member','ci-archive-lifecycle-member');
        $foreign=ArchiveFixtures::account('ci-archive-lifecycle-foreign','ci-archive-lifecycle-member');
        DB::table('user_settings')->whereIn('user_id',[$admin->id,$member->id,$foreign->id])->update(['language'=>'']);
        foreach (['ci-archive-lifecycle-admin'=>['login','create-games','admin-games'],
            'ci-archive-lifecycle-member'=>['login','create-games']] as $role=>$permissions) {
            $roleId=DB::table('user_roles')->where('name',$role)->value('id');
            foreach ($permissions as $permission) {
                $id=DB::table('user_permissions')->where('name',$permission)->value('id')
                    ?:DB::table('user_permissions')->insertGetId(['name'=>$permission]);
                DB::table('user_permission_role')->insertOrIgnore(['role_id'=>$roleId,'permission_id'=>$id]);
            }
        }
        $entry=ArchiveFixtures::game($member);
        DB::table('games')->where('id',$entry['game'])->update(['title'=>$title]);
        $bytes=ArchiveFixtures::zipBytes('RMArchiv-QA-TEST archive lifecycle 462');
        $base=(array)DB::table('games_files')->where('id',$entry['file'])->first();
        unset($base['id']);
        $files=[];
        foreach ($names as $state=>$name) {
            $data=array_replace($base,['filename'=>$name,'release_version'=>'RMArchiv-QA-TEST 462 '.$state,
                'filesize'=>strlen($bytes),'forbidden'=>(int)($state==='blocked'),'reason'=>$state==='blocked'?'Synthetic QA restriction':null,
                'deleted_at'=>$state==='active'?null:now()]);
            if ($state==='active') {
                DB::table('games_files')->where('id',$entry['file'])->update($data);
                $files[$state]=$entry['file'];
            } else $files[$state]=DB::table('games_files')->insertGetId($data);
            if ($state!=='missing') {
                lifecycleCheck($disk->put($name,$bytes));
                lifecycleCheck(hash_equals(hash('sha256',$bytes),hash_file('sha256',$disk->path($name))));
            }
        }
        $save=ArchiveFixtures::savegame($member,$files['active']);
        ArchiveFixtures::savegame($foreign,$files['active']);
        $digest=sha1('synthetic lifecycle member');
        lifecycleCheck($disk->put('games_hashed/'.substr($digest,0,2).'/'.$digest,'synthetic lifecycle member'));
        $hashId=DB::table('player_file_hashes')->insertGetId(['filehash'=>$digest,'supported'=>1,'description'=>'Synthetic #462']);
        DB::table('player_file_gamefile_rel')->insert(['gamefile_id'=>$files['active'],'file_hash_id'=>$hashId,'orig_filename'=>'fixture.txt']);
        DB::table('player_indexjson')->insert(['gamefile_id'=>$files['active'],'key'=>'fixture','value'=>'fixture','filename'=>'fixture.txt']);
        $f=['game'=>$entry['game'],'files'=>$files,'save'=>$save,'adminId'=>$admin->id,'sha256'=>hash('sha256',$bytes),
            'digest'=>$digest,'admin'=>'ci-archive-lifecycle-admin@example.invalid','member'=>'ci-archive-lifecycle-member@example.invalid',
            'foreign'=>'ci-archive-lifecycle-foreign@example.invalid','password'=>'fixture-password-not-for-deployment'];
        $f['snapshot']=lifecycleSnapshot($f);
        $old=umask(0077);
        try {
            $fp=fopen($path,'xb');
            lifecycleCheck(is_resource($fp));
            $data=json_encode($f,JSON_THROW_ON_ERROR);
            lifecycleCheck(fwrite($fp,$data)===strlen($data) && fflush($fp));
            fclose($fp);
        } finally {umask($old);}
        echo "Isolated archive lifecycle fixture ready.\n";
    } elseif ($mode==='verify') {
        $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        lifecycleCheck(hash_equals($f['snapshot'],lifecycleSnapshot($f)));
        foreach ($names as $state=>$name) {
            $file=DB::table('games_files')->where('id',$f['files'][$state])->where('game_id',$f['game'])->sole();
            lifecycleCheck(($file->deleted_at===null)===($state==='active')
                && (int)$file->forbidden===(int)($state==='blocked'));
            lifecycleCheck($state==='missing' ? !$disk->exists($name)
                : hash_equals($f['sha256'],hash_file('sha256',$disk->path($name))));
            $audit=DB::table('activity_log')->where('log_name','archive')
                ->where('subject_type',\App\Models\GamesFile::class)->where('subject_id',$file->id)->orderBy('id')->get();
            $events=$state==='active'?array_merge(...array_fill(0,12,['archive-withdrawn','archive-restored']))
                :($state==='blocked'?['archive-restored','archive-withdrawn']:[]);
            lifecycleCheck($audit->pluck('description')->all()===$events);
            foreach ($audit as $event) {
                lifecycleCheck((int)$event->causer_id===(int)$f['adminId'] && $event->causer_type===\App\Models\User::class
                    && (int)(json_decode($event->properties,true,512,JSON_THROW_ON_ERROR)['game_id']??0)===(int)$f['game']);
            }
        }
        unlink($path);
        // Final fixture in disposable CI only; its DB and storage are destroyed with the runner.
        echo "Archive lifecycle exact original SHA-256, save/index/hash relations, audit sequence and final restrictions PASS.\n";
    } else throw new RuntimeException('Expected setup or verify.');
} catch (\Throwable $e) {
    fwrite(STDERR,"Isolated archive lifecycle fixture failed.\n");
    exit(1);
}
