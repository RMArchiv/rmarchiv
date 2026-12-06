<?php
declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';
if (getenv('GITHUB_ACTIONS')!=='true' || getenv('APP_URL')!=='https://dev.rmarchiv.de:8443'
    || getenv('DB_HOST')!=='127.0.0.1' || getenv('DB_TEST_HOST')!=='127.0.0.1'
    || getenv('RMARCHIV_TEST_ISOLATED')!=='1' || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Only disposable CI may use the MV adapter fixture.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;

function requireMv(bool $ok,string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
requireMv($app->environment('testing') && config('database.default')==='mysql'
    && config('session.isolated')===true && config('session.driver')==='database' && !config('oidc.enabled')
    && config('cache.default')==='file','Unsafe MV fixture environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $connection=config('database.connections.'.$name);
    requireMv($connection['host']==='127.0.0.1' && $connection['database']==='rmarchiv_test'
        && $connection['username']==='rmarchiv_test','Unsafe MV fixture database.');
}
$manifest=getenv('RUNNER_TEMP').'/rm-mv-fixture.json';
$archive='games/RMArchiv-QA-TEST-mv-adapter-657.zip';
$title='RMArchiv-QA-TEST synthetic MV adapter (not engine)';
$disk=Storage::disk('local');
$mode=$argv[1]??'';
if ($mode==='setup') {
    requireMv(!file_exists($manifest)&&!$disk->exists($archive)&&!DB::table('games')->where('title',$title)->exists(),'Fixture already exists.');
    $f=DB::transaction(function () use ($title,$archive) {
        $accounts=[];
        foreach (['member','admin'] as $role) {
            $name='ci-mv-657-'.$role;
            requireMv(!DB::table('users')->where('name',$name)->exists(),'Existing MV fixture user.');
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
    $zip=new ZipArchive();
    requireMv($zip->open($disk->path($archive),ZipArchive::CREATE|ZipArchive::EXCL)===true,'Cannot create MV test archive.');
    $zip->addFromString('www/index.html','<!doctype html><html><head><link rel="stylesheet" href="css/fixture.css"></head><body><p id="fixture-state">loading</p><p id="fixture-save"></p><canvas id="fixture-canvas" tabindex="0" width="160" height="90"></canvas><input id="fixture-input" aria-label="Synthetic save value"><button id="fixture-save-button">Save</button><script src="js/engine.js"></script></body></html>');
    $zip->addFromString('www/css/fixture.css','#fixture-state {color:rgb(0,100,0)}');
    $zip->addFromString('www/data/fixture.json','{"value":"synthetic"}');
    // Original interface harness, NOT an RPG Maker MV engine or compression implementation.
    $zip->addFromString('www/js/engine.js', <<<'JS'
window.StorageManager={};
// Native Window methods need their Window receiver in Chromium.
window.LZString={compressToBase64:value=>window.btoa(value),decompressFromBase64:value=>window.atob(value)};
window.DataManager={
    makeSavefileInfo:()=>({title:'Original synthetic adapter fixture'}),
    saveGlobalInfo:value=>StorageManager.saveToWebStorage(0,JSON.stringify(value)),
};
window.onload=async()=>{
    const checks={};
    for(const [key,fn] of Object.entries({parent:()=>parent.document.body,cookie:()=>document.cookie,storage:()=>localStorage.length,indexedDB:()=>indexedDB.open('forbidden')})){
        try{fn();checks[key]='accessible';}catch(_){checks[key]='blocked';}
    }
    try{await fetch('/user_settings');checks.network='accessible';}catch(_){checks.network='blocked';}
    const asset=await (await fetch('data/fixture.json',{credentials:'omit'})).json();
    const canvas=document.getElementById('fixture-canvas');
    window.Graphics={_canvas:canvas,frameCount:0};
    window.SceneManager={_scene:{isActive:()=>true},isCurrentSceneStarted:()=>true};
    const context=canvas.getContext('2d');
    function draw(){Graphics.frameCount++;context.fillStyle='#267b42';context.fillRect(0,0,160,90);requestAnimationFrame(draw);}
    draw();
    // Real uncaught JavaScript exception in the sandbox, not a forged message or DOM event.
    canvas.addEventListener('keydown',event=>{
        if(event.isTrusted && event.key==='F8') setTimeout(()=>{throw new Error('Synthetic runtime failure');},0);
    });
    document.getElementById('fixture-state').textContent=JSON.stringify({checks,asset});
    document.getElementById('fixture-save').textContent=StorageManager.loadFromWebStorage(2)||'empty';
    document.getElementById('fixture-save-button').addEventListener('click',()=>{
        StorageManager.backup(2);
        StorageManager.saveToWebStorage(2,JSON.stringify({fixture:document.getElementById('fixture-input').value}));
        document.getElementById('fixture-save').textContent=StorageManager.loadFromWebStorage(2);
    });
};
JS);
    requireMv($zip->close(),'Cannot finalize MV archive.');
    DB::table('games_files')->where('id',$f['file'])->update(['filesize'=>$disk->size($archive)]);
    $old=umask(0077);
    try {
        $fp=fopen($manifest,'xb');
        requireMv(is_resource($fp),'Cannot create fixture manifest.');
        $data=json_encode($f,JSON_THROW_ON_ERROR);
        requireMv(fwrite($fp,$data)===strlen($data)&&fflush($fp),'Cannot write manifest.');
        fclose($fp);
    } finally {umask($old);}
    echo "Original synthetic MV adapter fixture ready (not an actual MV engine).\n";
} elseif ($mode==='verify' || $mode==='empty') {
    $f=json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR);
    $saves=DB::table('games_savegames')->where('gamefile_id',$f['file']);
    $sessions=DB::table('play_sessions')->where('gamefile_id',$f['file']);
    if ($mode==='empty') {
        requireMv(!$sessions->exists()&&!$saves->exists(),'Disabled tracking smoke mutated fixture.');
        echo "MV adapter flag-off zero saves and sessions PASS.\n";
    } else {
        $proof=json_decode(file_get_contents(getenv('RUNNER_TEMP').'/rm-mv-proof.json'),true,512,JSON_THROW_ON_ERROR);
        requireMv($saves->count()===1&&$sessions->count()===3,'Expected only admin save and three terminal sessions after member erasure.');
        $save=$saves->where('user_id',$f['accounts']['admin']['id'])->where('slot_id',2)->first();
        requireMv($save && hash_equals($proof['hash'],hash('sha256',$save->save_data)),'MV save bytes mismatch.');
        $session=(clone $sessions)->where('user_id',$f['accounts']['admin']['id'])->where('session_key',$proof['key'])->first();
        requireMv($session && $session->state==='ended' && (int)$session->seconds===$proof['seconds']
            && (int)$session->last_sequence===$proof['sequence'] && $proof['seconds']>=14,'MV terminal receipt mismatch.');
        $sum=DB::table('play_session_credits')->where('session_id',$session->id)->selectRaw('SUM(end_epoch-start_epoch) AS total')->first();
        requireMv((int)$sum->total===$proof['seconds'],'MV credit receipt mismatch.');
        requireMv(!DB::table('play_sessions')->where('user_id',$f['accounts']['member']['id'])->exists(),'Erased member session remains.');
        requireMv(array_column($proof['lifecycle'],'kind')===['runtime-fault','tab-close'],'Missing lifecycle proof.');
        $keys=[$proof['key']];
        foreach ($proof['lifecycle'] as $entry) {
            requireMv(!in_array($entry['key'],$keys,true),'Lifecycle key reused.');
            $keys[]=$entry['key'];
            $terminal=(clone $sessions)->where('user_id',$f['accounts']['admin']['id'])->where('session_key',$entry['key'])->first();
            requireMv($terminal && $terminal->state==='ended' && $terminal->last_event==='end'
                && (int)$terminal->seconds===$entry['seconds'] && $entry['seconds']>=14
                && (int)$terminal->last_sequence===$entry['sequence'] && $entry['sequence']===2,'Lifecycle terminal receipt mismatch.');
            $credits=DB::table('play_session_credits')->where('session_id',$terminal->id)->get();
            requireMv($credits->count()===1 && (int)$credits[0]->sequence===1
                && (int)$credits[0]->end_epoch-(int)$credits[0]->start_epoch===$entry['seconds'],'Unconfirmed lifecycle tail credited.');
        }
        echo "MV adapter persisted exact admin save and terminal credits, member erased and stale bridge refused PASS.\n";
        echo "MV sandbox runtime error and native tab close: exact terminal rows, single heartbeat interval each, zero tail credit PASS.\n";
    }
} elseif ($mode==='cleanup') {
    $f=json_decode(file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR);
    requireMv(DB::table('games')->where('id',$f['game'])->where('title',$title)->exists()
        && DB::table('games_files')->where('id',$f['file'])->where('game_id',$f['game'])->where('filename',$archive)->exists(),'Fixture identity mismatch.');
    $actors=array_column($f['accounts'],'id');
    DB::transaction(function () use ($f,$actors) {
        DB::table('play_sessions')->where('gamefile_id',$f['file'])->whereIn('user_id',$actors)->delete();
        DB::table('games_savegames')->where('gamefile_id',$f['file'])->whereIn('user_id',$actors)->delete();
        requireMv(!DB::table('games_savegames')->where('gamefile_id',$f['file'])->exists()
            && !DB::table('play_sessions')->where('gamefile_id',$f['file'])->exists(),'Unexpected foreign fixture data.');
        DB::table('player_indexjson')->where('gamefile_id',$f['file'])->delete();
        DB::table('games_files')->where('id',$f['file'])->where('game_id',$f['game'])->delete();
    });
    requireMv(!$disk->exists($archive)||$disk->delete($archive),'MV fixture archive cleanup failed.');
    unlink($manifest);
    echo "Exact disposable MV adapter cleanup PASS.\n";
} else {
    throw new RuntimeException('Expected setup, empty, verify or cleanup.');
}
