<?php
declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';
if (getenv('GITHUB_ACTIONS')!=='true' || getenv('APP_URL')!=='https://dev.rmarchiv.de:8443'
    || getenv('DB_HOST')!=='127.0.0.1' || getenv('DB_TEST_HOST')!=='127.0.0.1'
    || getenv('RMARCHIV_TEST_ISOLATED')!=='1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Only disposable CI may use the genuine B1 fixture.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

function requireB1(bool $ok,string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
requireB1($app->environment('testing') && config('database.default')==='mysql'
    && config('session.isolated')===true && config('session.driver')==='database' && !config('oidc.enabled')
    && config('cache.default')==='file','Unsafe B1 fixture environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $connection=config('database.connections.'.$name);
    requireB1($connection['host']==='127.0.0.1' && $connection['database']==='rmarchiv_test'
        && $connection['username']==='rmarchiv_test','Unsafe B1 fixture database.');
}
$root=getenv('RUNNER_TEMP');
$manifest=$root.'/rm-mv-b1.json';
$archive='games/RMArchiv-QA-TEST-mv-b1-663.zip';
$title='RMArchiv-QA-TEST genuine B1 MV fixture';
$disk=Storage::disk('local');
$mode=$argv[1]??'';
if ($mode==='setup') {
    requireB1(!file_exists($manifest)&&!$disk->exists($archive)&&!DB::table('games')->where('title',$title)->exists(),'B1 fixture already exists.');
    $source=$root.'/rm-mv-b1.zip';
    requireB1(is_file($source)&&!is_link($source)&&filesize($source)<=10*1024*1024,'Missing bounded B1 ZIP.');
    $zip=new ZipArchive();
    requireB1($zip->open($source,ZipArchive::RDONLY)===true,'B1 ZIP invalid.');
    try {
        $hashes=json_decode($zip->getFromName('www/licenses/FILE-SHA256.json'),true,512,JSON_THROW_ON_ERROR);
        requireB1(is_array($hashes)&&count($hashes)+1===$zip->numFiles,'B1 manifest incomplete.');
        foreach ($hashes as $name=>$digest) {
            $bytes=$zip->getFromName('www/'.$name);
            requireB1(is_string($bytes)&&hash_equals($digest,hash('sha256',$bytes)),'B1 file digest mismatch.');
        }
    } finally {$zip->close();}
    $f=DB::transaction(function () use ($title,$archive) {
        $accounts=[];
        foreach (['member','admin'] as $role) {
            $name='ci-mv-b1-'.$role;
            requireB1(!DB::table('users')->where('name',$name)->exists(),'Existing B1 fixture user.');
            $actor=ArchiveFixtures::account($name,$role);
            DB::table('user_settings')->where('user_id',$actor->id)->update(['language'=>'en']);
            $accounts[$role]=['id'=>$actor->id,'email'=>$name.'@example.invalid'];
        }
        $entry=ArchiveFixtures::game(\App\Models\User::findOrFail($accounts['member']['id']));
        DB::table('games')->where('id',$entry['game'])->update(['title'=>$title]);
        DB::table('games_files')->where('id',$entry['file'])->update(['filename'=>$archive]);
        DB::table('player_indexjson')->insert(['gamefile_id'=>$entry['file'],'key'=>'mv','value'=>'www/','filename'=>null]);
        return $entry+['accounts'=>$accounts,'password'=>'fixture-password-not-for-deployment'];
    });
    $disk->makeDirectory('games');
    requireB1($disk->put($archive,file_get_contents($source)),'Cannot write synthetic B1 archive.');
    DB::table('games_files')->where('id',$f['file'])->update(['filesize'=>$disk->size($archive)]);
    $old=umask(0077);
    try {
        $fp=fopen($manifest,'xb');
        requireB1(is_resource($fp),'Cannot create B1 fixture manifest.');
        $data=json_encode($f,JSON_THROW_ON_ERROR);
        requireB1(fwrite($fp,$data)===strlen($data)&&fflush($fp),'Cannot write B1 manifest.');
        fclose($fp);
    } finally {umask($old);}
    echo "Genuine B1 MV fixture ready.\n";
} elseif ($mode==='empty' || $mode==='verify' || $mode==='cleanup') {
    $f=json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR);
    $saves=DB::table('games_savegames')->where('gamefile_id',$f['file']);
    $sessions=DB::table('play_sessions')->where('gamefile_id',$f['file']);
    if ($mode==='empty') {
        requireB1(!$sessions->exists()&&!$saves->exists(),'Disabled B1 tracking mutated fixture.');
        echo "B1 tracking OFF: no save or session rows PASS.\n";
    } elseif ($mode==='verify') {
        $proof=json_decode(file_get_contents($root.'/rm-mv-b1-proof.json'),true,512,JSON_THROW_ON_ERROR);
        requireB1(array_keys($proof)===['member','admin']&&$saves->count()===2&&$sessions->count()===2,'Expected two separate B1 saves and sessions.');
        requireB1($proof['member']['position']!==$proof['admin']['position']&&$proof['member']['hash']!==$proof['admin']['hash'],'B1 account saves not distinct.');
        foreach ($proof as $role=>$row) {
            $actor=$f['accounts'][$role]['id'];
            $save=(clone $saves)->where('user_id',$actor)->where('slot_id',1)->first();
            requireB1($save&&hash_equals($row['hash'],hash('sha256',$save->save_data)),'B1 compressed save bytes mismatch.');
            $payload=json_decode($save->save_data,true,512,JSON_THROW_ON_ERROR);
            $info=json_decode($payload['global'],true,512,JSON_THROW_ON_ERROR);
            requireB1($info['globalId']==='RPGMV'&&$info['title']==='RMArchiv B1 - Green Room','B1 engine metadata mismatch.');
            $session=(clone $sessions)->where('user_id',$actor)->where('session_key',$row['key'])->first();
            requireB1($session&&$session->state==='ended'&&(int)$session->seconds===$row['seconds']
                &&(int)$session->last_sequence===$row['sequence']&&$row['seconds']>=14,'B1 session receipt mismatch.');
            $sum=DB::table('play_session_credits')->where('session_id',$session->id)->selectRaw('SUM(end_epoch-start_epoch) AS total')->first();
            requireB1((int)$sum->total===$row['seconds'],'B1 credited intervals mismatch.');
        }
        echo "B1 exact persisted compressed engine saves and terminal credits for two separate accounts PASS.\n";
    } else {
        requireB1(DB::table('games')->where('id',$f['game'])->where('title',$title)->exists()
            && DB::table('games_files')->where('id',$f['file'])->where('game_id',$f['game'])->where('filename',$archive)->exists(),'B1 fixture identity mismatch.');
        $actors=array_column($f['accounts'],'id');
        DB::transaction(function () use ($f,$actors) {
            DB::table('play_sessions')->where('gamefile_id',$f['file'])->whereIn('user_id',$actors)->delete();
            DB::table('games_savegames')->where('gamefile_id',$f['file'])->whereIn('user_id',$actors)->delete();
            requireB1(!DB::table('games_savegames')->where('gamefile_id',$f['file'])->exists()
                && !DB::table('play_sessions')->where('gamefile_id',$f['file'])->exists(),'Unexpected foreign B1 fixture data.');
            DB::table('player_indexjson')->where('gamefile_id',$f['file'])->delete();
            DB::table('games_files')->where('id',$f['file'])->where('game_id',$f['game'])->delete();
        });
        requireB1(!$disk->exists($archive)||$disk->delete($archive),'B1 fixture archive cleanup failed.');
        unlink($manifest);
        echo "Exact disposable B1 fixture cleanup PASS.\n";
    }
} else {
    throw new RuntimeException('Expected setup, empty, verify or cleanup.');
}
