<?php

declare(strict_types=1);

if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('RMARCHIV_TEST_ISOLATED') !== '1'
    || getenv('APP_URL') !== 'https://dev.rmarchiv.de:8443' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Disposable HTTPS CI only.');
}
require dirname(__DIR__).'/tests/bootstrap.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

function requireBackupFixture(bool $ok,string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
requireBackupFixture($app->environment('testing') && config('session.isolated')===true
    && config('database.default')==='mysql' && !config('oidc.enabled'),'Unsafe backup fixture environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $c=config('database.connections.'.$name);
    requireBackupFixture($c['host']==='127.0.0.1' && $c['database']==='rmarchiv_test'
        && $c['username']==='rmarchiv_test','Unsafe backup fixture database.');
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-backup-transfer.json';
$tokenPath=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-backup-transfer.token';
$accountName='ci-backup-transfer-751';
$filename='games/RMArchiv-QA-TEST-backup-transfer-449.zip';
$missing='games/RMArchiv-QA-TEST-backup-transfer-449-absent.zip';
$title='RMArchiv-QA-TEST Backup transfer 449';
$disk=Storage::disk('local');
$mode=$argv[1]??'';
function backupSnapshot(array $files): string
{
    return hash('sha256',json_encode([
        DB::table('games_files')->whereIn('id',$files)->orderBy('id')->get()->all(),
        DB::table('user_download_log')->whereIn('gamefile_id',$files)->orderBy('id')->get()->all(),
    ],JSON_THROW_ON_ERROR));
}
if ($mode==='setup') {
    requireBackupFixture(\App\Services\BackupTokens::enabled() && !file_exists($path) && !file_exists($tokenPath)
        && !DB::table('users')->where('name',$accountName)->exists()
        && !$disk->exists($filename) && !$disk->exists($missing)
        && !DB::table('games')->where('title',$title)->exists(),'Existing backup fixture.');
    $actor=\App\Models\User::where('name','ci-browser-session')->firstOrFail();
    $bytes=ArchiveFixtures::zipBytes('synthetic backup acceptance bytes');
    requireBackupFixture($disk->put($filename,$bytes),'Cannot create synthetic backup ZIP.');
    $f=DB::transaction(function () use ($actor,$filename,$missing,$title,$bytes) {
        $entry=ArchiveFixtures::game($actor);
        DB::table('games')->where('id',$entry['game'])->update(['title'=>$title]);
        DB::table('games_files')->where('id',$entry['file'])->update(['filename'=>$filename,'filesize'=>strlen($bytes)]);
        $base=(array)DB::table('games_files')->where('id',$entry['file'])->first();
        unset($base['id']);
        $forbidden=DB::table('games_files')->insertGetId(array_replace($base,[
            'forbidden'=>1,'reason'=>'Synthetic denied fixture','release_version'=>'RMArchiv-QA-TEST forbidden',
        ]));
        $absent=DB::table('games_files')->insertGetId(array_replace($base,[
            'filename'=>$missing,'release_version'=>'RMArchiv-QA-TEST missing',
        ]));
        return ['game'=>$entry['game'],'id'=>$entry['file'],'forbidden'=>$forbidden,'absent'=>$absent,
            'size'=>strlen($bytes),'sha256'=>hash('sha256',$bytes)];
    });
    $machine=ArchiveFixtures::account($accountName);
    $token=ArchiveFixtures::backupToken($machine);
    $f['machine']=(int)$machine->id;
    $f['snapshot']=backupSnapshot([$f['id'],$f['forbidden'],$f['absent']]);
    $old=umask(0077);
    try {
        $secretFile=fopen($tokenPath,'xb');
        requireBackupFixture(is_resource($secretFile),'Cannot create private synthetic token file.');
        requireBackupFixture(fwrite($secretFile,$token)===64 && fflush($secretFile),'Cannot write synthetic token file.');
        fclose($secretFile);
        unset($token);
        $fp=fopen($path,'xb');
        requireBackupFixture(is_resource($fp),'Cannot create backup manifest.');
        $json=json_encode($f,JSON_THROW_ON_ERROR);
        requireBackupFixture(fwrite($fp,$json)===strlen($json)&&fflush($fp),'Cannot write backup manifest.');
        fclose($fp);
    } finally {umask($old);}
    echo "Isolated backup transfer fixture ready.\n";
} elseif ($mode==='cleanup') {
    $f=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $files=array_map('intval',[$f['id'],$f['forbidden'],$f['absent']]);
    requireBackupFixture(count(array_unique($files))===3 && DB::table('games')->where('id',$f['game'])->where('title',$title)->exists(),'Backup fixture identity mismatch.');
    foreach ([$filename,$filename,$missing] as $i=>$name) {
        requireBackupFixture(DB::table('games_files')->where('id',$files[$i])->where('game_id',$f['game'])->where('filename',$name)->exists(),'Backup version identity mismatch.');
    }
    $unchanged=hash_equals($f['snapshot'],backupSnapshot($files))
        && hash_equals($f['sha256'],(string)hash_file('sha256',$disk->path($filename))) && !$disk->exists($missing);
    $machine=\App\Models\User::findOrFail($f['machine']);
    requireBackupFixture($machine->name===$accountName && $machine->email===$accountName.'@example.invalid','Backup identity mismatch.');
    $used=$machine->backup_token_created_at!==null && $machine->backup_token_last_used_at!==null;
    DB::transaction(function () use ($files,$f,$machine) {
        DB::table('permission_user')->where('user_id',$machine->id)->where('user_type',\App\Models\User::class)->delete();
        DB::table('user_role_user')->where('user_id',$machine->id)->where('user_type',\App\Models\User::class)->delete();
        DB::table('user_settings')->where('user_id',$machine->id)->delete();
        DB::table('users')->where('id',$machine->id)->where('name',$machine->name)->delete();
        DB::table('games_files')->whereIn('id',$files)->where('game_id',$f['game'])->delete();
        DB::table('games')->where('id',$f['game'])->delete();
    });
    requireBackupFixture($disk->delete($filename) && !$disk->exists($filename)
        && !DB::table('games_files')->whereIn('id',$files)->exists(),'Backup fixture cleanup failed.');
    requireBackupFixture(!DB::table('users')->where('id',$f['machine'])->exists() && unlink($tokenPath),'Backup identity cleanup failed.');
    unlink($path);
    requireBackupFixture($used,'No actual successful token usage recorded.');
    requireBackupFixture($unchanged,'Backup transfer changed original or download records.');
    echo "Backup original, versions, download counters and logs unchanged, exact fixture cleanup PASS.\n";
} else {
    throw new RuntimeException('Expected setup or cleanup.');
}
