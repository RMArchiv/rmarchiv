<?php

declare(strict_types=1);

require dirname(__DIR__).'/tests/bootstrap.php';

if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
    || getenv('RMARCHIV_RESTORE_CI')!=='1' || getenv('APP_URL')!=='http://localhost'
    || getenv('DB_HOST')!=='127.0.0.1' || getenv('DB_TEST_HOST')!=='127.0.0.1'
    || !getenv('RUNNER_TEMP')) {
    throw new RuntimeException('Only disposable CI may exercise the restore barrier.');
}
$app=require dirname(__DIR__).'/bootstrap/app.php';
// The legacy application hard-codes database sessions and has no mail.default.
// Use the same isolated configuration as the PHPUnit base class, only after
// the disposable CI/environment guard above. Never change deployed config.
$app->afterBootstrapping(\Illuminate\Foundation\Bootstrap\LoadConfiguration::class, static function ($app): void {
    $app['config']->set([
        'app.debug'=>false,'session.driver'=>'array','session.domain'=>null,
        'cache.default'=>'array','mail.default'=>'array',
        'mail.mailers.array'=>['transport'=>'array'],'scout.driver'=>'null',
        'nightwatch.enabled'=>false,'debugbar.enabled'=>false,'oidc.enabled'=>false,
    ]);
});
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
// Laravel's console exception renderer can return exit status zero in a
// standalone PHP entrypoint. Fail explicitly without exposing row values.
set_exception_handler(static function (\Throwable $error): void {
    fwrite(STDERR,'Restore fixture failed at '.basename($error->getFile()).':'.$error->getLine()."\n");
    exit(1);
});

use App\Models\User;
use App\Services\CommunityPlaytimeConsent;
use App\Services\ManualPlaytime;
use App\Services\PlaySessions;
use App\Services\PlaytimePrivacy;
use App\Services\PlaytimeRestoreBarrier;
use App\Services\PrivacyDatabaseInventory;
use App\Services\IsolatedErasureJournal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ArchiveFixtures;

function ensureRestore(bool $ok,string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
ensureRestore($app->environment('testing') && config('database.default')==='mysql'
    && !config('oidc.enabled') && config('cache.default')==='array'
    && config('session.driver')==='array' && config('mail.default')==='array'
    && config('playtime.community_public_enabled')===false
    && config('playtime.community_aggregation_enabled')===false,'Unsafe restore fixture environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $db=config('database.connections.'.$name);
    ensureRestore($db['host']==='127.0.0.1' && $db['database']==='rmarchiv_test'
        && $db['username']==='rmarchiv_test','Unsafe restore fixture database.');
}

$root=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-playtime-restore';
$scope='rmarchiv-ci-restore';
$manifest=$root.'/fixture.json';
$checkpoint=$root.'/current-checkpoint.json';
$digestPath=$root.'/current-checkpoint.sha256';
$suspensionCheckpoint=$root.'/suspension-checkpoint.json';
$suspensionDigest=$root.'/suspension-checkpoint.sha256';
$journalRoot=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-erasure-journal';
$headRoot=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-erasure-head';
$journalPath=$journalRoot.'/current.journal';
$keyPath=$headRoot.'/key';
$headPath=$headRoot.'/head.json';
$nativeJournal=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-native-erasure-journal';
$nativeHead=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-native-erasure-head';
$nativeScope='rmarchiv-ci-native-restore';
$nativeReceipt=$root.'/native-receipt.json';
$mode=$argv[1]??'';
$barrier=app(PlaytimeRestoreBarrier::class);
$tables=['play_sessions','play_session_credits','user_manual_playtimes','playtime_generations','playtime_community_consents'];

function privateWrite(string $path,string $bytes): void
{
    $old=umask(0077);
    try {
        $fp=fopen($path,'xb');
        ensureRestore(is_resource($fp),'Cannot create disposable restore evidence.');
        try {
            ensureRestore(fwrite($fp,$bytes)===strlen($bytes) && fflush($fp) && fsync($fp),'Cannot write disposable restore evidence.');
        } finally {fclose($fp);}
    } finally {umask($old);}
}
// This is an independent head *simulation*, not a production trust service.
function publishRestoreHead(string $path,array $head): void
{
    privateWrite($path.'.next',json_encode($head,JSON_THROW_ON_ERROR));
    ensureRestore(rename($path.'.next',$path),'Cannot acknowledge isolated journal head.');
}
function expectRejected(callable $fn,string $reason): void
{
    try {$fn();} catch (RuntimeException $e) {
        ensureRestore($e->getMessage()===$reason,'Unexpected checkpoint rejection reason.');
        return;
    }
    throw new RuntimeException('Invalid checkpoint unexpectedly accepted.');
}
function expectConflict(callable $fn): void
{
    try {$fn();} catch (HttpExceptionInterface $e) {
        ensureRestore($e->getStatusCode()===409,'Wrong stale mutation status.');
        return;
    }
    throw new RuntimeException('Stale mutation unexpectedly accepted.');
}
function nativeRestore(string $phase,string $scope,string $journal,string $head,array $options=[],bool $success=true): ?array
{
    $code=\Illuminate\Support\Facades\Artisan::call('privacy:restore-checkpoint',[
        'phase'=>$phase,'scope'=>$scope,'journal-dir'=>$journal,'head-dir'=>$head,'--ci'=>true,
    ]+$options);
    ensureRestore($code===($success?0:1),'Native restore command exit status mismatch: '.$phase);
    if (!$success) return null;
    $receipt=json_decode(trim(\Illuminate\Support\Facades\Artisan::output()),true,8,JSON_THROW_ON_ERROR);
    ensureRestore(is_array($receipt)&&($receipt['promotion_authorized']??null)===false
        && ($receipt['phase']??null)===$phase,'Invalid native restore command receipt.');
    return $receipt;
}
// This CI schema is disposable and no application writers are running.
// Real DEV requires a separately retained privileged table-list pin.
function fullInventoryRestore(?array $expected=null): array
{
    $db=DB::connection('mysql');
    $names=$db->select('SELECT TABLE_NAME AS table_name FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME',[$db->getDatabaseName()]);
    $names=array_map(fn($row)=>(string)$row->table_name,$names);
    sort($names,SORT_STRING);
    $pin=$expected['table_list_sha256']??hash('sha256',implode("\n",$names)."\n");
    $db->statement('SET TRANSACTION READ ONLY');
    return $db->transaction(fn()=> $expected===null
        ? app(PrivacyDatabaseInventory::class)->capture($db,$pin)
        : app(PrivacyDatabaseInventory::class)->verify($db,$pin,$expected['inventory_sha256']));
}
function emptyRestore(array $tables): void
{
    ensureRestore(!DB::table('users')->exists(),'Expected migrated, empty CI users.');
    foreach ($tables as $table) ensureRestore(!DB::table($table)->exists(),'Expected empty CI playtime tables.');
}
function stateRestore(array $tables): array
{
    $state=[];
    foreach ($tables as $table) {
        $query=DB::table($table);
        foreach (match($table) {
            'play_session_credits'=>['session_id','sequence'],
            'playtime_generations','playtime_community_consents'=>['user_id'],
            default=>['id'],
        } as $column) $query->orderBy($column);
        $state[$table]=$query->get()->map(fn($row)=>(array)$row)->all();
    }
    return $state;
}
function noTimeRestore(int $id): void
{
    ensureRestore(!DB::table('play_sessions')->where('user_id',$id)->exists()
        && !DB::table('user_manual_playtimes')->where('user_id',$id)->exists(),'Erased playtime survived restore reconciliation.');
}

config(['library.enabled'=>true,'playtime.enabled'=>true,'playtime.community_consent_enabled'=>true]);
$sessions=app(PlaySessions::class);
$manual=app(ManualPlaytime::class);
$consent=app(CommunityPlaytimeConsent::class);

if ($mode==='schema') {
    // This mode is reached only after the disposable CI and DB identity guards.
    ensureRestore(\Illuminate\Support\Facades\Artisan::call('migrate',['--force'=>true])===0,'Isolated schema migration failed.');
    emptyRestore($tables);
    echo "Isolated restore schema ready PASS.\n";
} elseif ($mode==='empty') {
    emptyRestore($tables);
    echo "Isolated restore database empty PASS.\n";
} elseif ($mode==='prepare') {
    emptyRestore($tables);
    ensureRestore(!file_exists($manifest)&&!file_exists($checkpoint)&&!file_exists($digestPath),'Restore evidence already exists.');
    $catalog=ArchiveFixtures::account('ci-restore-647-catalog');
    $actors=[
        'erased'=>ArchiveFixtures::account('ci-restore-647-erased'),
        'preserved'=>ArchiveFixtures::account('ci-restore-647-preserved','admin'),
        'deleted'=>ArchiveFixtures::account('ci-restore-647-deleted'),
    ];
    $game=ArchiveFixtures::game($catalog);
    // Existing suspension must survive restoration without changing its history.
    DB::table('users')->where('id',$catalog->id)->update(['banned_at'=>now()]);
    $ids=['catalog'=>$catalog->id];
    $key='00000000-0000-4000-8000-000000000647';
    $n=0;
    Carbon::setTestNow(now('UTC')->startOfSecond());
    try {
        foreach ($actors as $role=>$actor) {
            $ids[$role]=$actor->id;
            $manual->replace($actor,$game['game'],['seconds'=>111*(++$n),'revision'=>0],0);
            $consent->replace($actor,true,0,CommunityPlaytimeConsent::POLICY_VERSION,0);
            $sessions->start($actor,$game['game'],$game['file'],$key,0);
            Carbon::setTestNow(now('UTC')->addSeconds(15));
            $receipt=$sessions->event($actor,$key,1,'heartbeat',0,$game['file']);
            ensureRestore($receipt['state']==='active' && $receipt['seconds']===15,'Unexpected fixture heartbeat.');
        }
    } finally {Carbon::setTestNow();}
    ensureRestore(DB::table('play_session_credits')->count()===3,'Missing pre-backup credits.');
    $fullInventory=fullInventoryRestore();
    ensureRestore($fullInventory['tables']>count($tables) && $fullInventory['promotion_authorized']===false,'Incomplete full database inventory.');
    privateWrite($manifest,json_encode(['ids'=>$ids,'game'=>$game,'key'=>$key,'full_inventory'=>$fullInventory],JSON_THROW_ON_ERROR));
    echo "Disposable pre-erasure backup fixture ready.\n";
} elseif ($mode==='erase' || $mode==='reconcile') {
    $f=json_decode(file_get_contents($manifest),true,8,JSON_THROW_ON_ERROR);
    $ids=$f['ids'];
    ensureRestore(DB::table('users')->count()===4 && DB::table('play_sessions')->count()===3
        && DB::table('play_session_credits')->count()===3 && DB::table('user_manual_playtimes')->count()===3
        && DB::table('playtime_community_consents')->where('enabled',true)->count()===3,'Expected actual pre-erasure database rows.');
    foreach ($ids as $role=>$id) ensureRestore(DB::table('users')->where('id',$id)->where('name','ci-restore-647-'.$role)->exists(),'Unexpected restore fixture identity.');
    $erased=User::findOrFail($ids['erased']);
    $preserved=User::findOrFail($ids['preserved']);
    if ($mode==='erase') {
        $nativeBaseline=nativeRestore('baseline',$nativeScope,$nativeJournal,$nativeHead);
        ensureRestore($nativeBaseline['head']['sequence']===1,'Native baseline missing.');
        nativeRestore('baseline',$nativeScope,$nativeJournal,$nativeHead,[],false);
        nativeRestore('intent',$nativeScope,$nativeJournal,$nativeHead,['--expected-head'=>str_repeat('f',64)],false);
        $nativeIntent=nativeRestore('intent',$nativeScope,$nativeJournal,$nativeHead,['--expected-head'=>$nativeBaseline['head']['digest']]);
        ensureRestore($nativeIntent['head']['sequence']===2,'Native intent missing.');
        nativeRestore('complete',$nativeScope,$nativeJournal,$nativeHead,['--expected-head'=>$nativeIntent['head']['digest']],false);
        // A generation advance without actual deletion cannot seal a tombstone.
        $oldGeneration=DB::table('playtime_generations')->where('user_id',$ids['erased'])->first();
        DB::table('playtime_generations')->updateOrInsert(['user_id'=>$ids['erased']],['generation'=>1]);
        nativeRestore('complete',$nativeScope,$nativeJournal,$nativeHead,['--expected-head'=>$nativeIntent['head']['digest']],false);
        if ($oldGeneration===null) DB::table('playtime_generations')->where('user_id',$ids['erased'])->delete();
        else DB::table('playtime_generations')->where('user_id',$ids['erased'])->update(['generation'=>$oldGeneration->generation]);
        nativeRestore('reapply',$nativeScope,$nativeJournal,$nativeHead,[
            '--expected-head'=>$nativeIntent['head']['digest'],
            '--restored-checkpoint'=>$nativeBaseline['checkpoint_sha256'],
        ],false);
        $journalKey=random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
        privateWrite($keyPath,$journalKey);
        $journal=new IsolatedErasureJournal($journalPath,$journalKey,$scope);
        $baseline=$barrier->capture($scope);
        $firstHead=$journal->append($baseline,null);
        ensureRestore($firstHead['sequence']===1 && $journal->current($firstHead)===$baseline,'Journal baseline failed.');
        ensureRestore($journal->append($baseline,null)===$firstHead,'Baseline retry duplicated a record.');
        publishRestoreHead($headPath,$firstHead);
        $intent=$journal->append($baseline,$firstHead,true);
        ensureRestore($intent['sequence']===2 && $journal->append($baseline,$firstHead,true)===$intent,'Intent retry duplicated a record.');
        expectRejected(fn()=>$journal->current($firstHead),'Journal head mismatch. Restore remains quarantined.');
        publishRestoreHead($headPath,$intent);
        expectRejected(fn()=>$journal->current($intent),'Unfinished erasure intent. Restore remains quarantined.');
        ensureRestore(app(PlaytimePrivacy::class)->erase($erased,0)===1,'Actual erasure failed.');
        $consent->replace($preserved,false,1,CommunityPlaytimeConsent::POLICY_VERSION,0);
        DB::table('users')->where('id',$ids['deleted'])->delete();
        noTimeRestore($ids['erased']);noTimeRestore($ids['deleted']);
        ensureRestore(DB::table('play_session_credits')->count()===1 && DB::table('users')->count()===3,'Erasure cascade failed.');
        // Captured AFTER erasure, outside the older SQL dump. No playtime bytes in checkpoint.
        $bytes=$barrier->capture($scope);
        // Separately capture an actual newer suspension in the synthetic source.
        DB::table('users')->where('id',$preserved->id)->update(['banned_at'=>now()]);
        $suspended=$barrier->capture($scope);
        privateWrite($suspensionCheckpoint,$suspended);
        privateWrite($suspensionDigest,hash('sha256',$suspended));
        DB::table('users')->where('id',$preserved->id)->update(['banned_at'=>null]);
        ensureRestore($barrier->capture($scope)===$bytes,'Synthetic suspension reset did not restore expected source.');
        $latestHead=$journal->append($bytes,$intent);
        ensureRestore($latestHead['sequence']===3 && $journal->append($bytes,$intent)===$latestHead
            && $journal->append($bytes,$latestHead)===$latestHead,'Journal retry duplicated or changed evidence.');
        $headMismatch='Journal head mismatch. Restore remains quarantined.';
        expectRejected(fn()=>$journal->current($firstHead),$headMismatch);
        expectRejected(fn()=>$journal->append($baseline,$firstHead),$headMismatch);
        ensureRestore($journal->current($latestHead)===$bytes,'Journal lost current checkpoint.');
        ensureRestore($journal->currentForRestore($latestHead,hash('sha256',$baseline))===$bytes,'Authenticated ancestor lookup failed.');
        expectRejected(fn()=>$journal->currentForRestore($latestHead,hash('sha256',$bytes)),
            'Restored checkpoint is not an earlier sealed journal record. Restore remains quarantined.');
        expectRejected(fn()=>$journal->currentForRestore($latestHead,str_repeat('f',64)),
            'Restored checkpoint is not an earlier sealed journal record. Restore remains quarantined.');
        $encrypted=file_get_contents($journalPath);
        ensureRestore(is_string($encrypted)&&!str_contains($encrypted,$bytes)
            && !str_contains($encrypted,'consent_revision'),'Journal contains plaintext checkpoint.');
        $lines=explode("\n",trim($encrypted));
        privateWrite($journalRoot.'/truncated.journal',$lines[0]."\n");
        $truncated=new IsolatedErasureJournal($journalRoot.'/truncated.journal',$journalKey,$scope);
        expectRejected(fn()=>$truncated->current($latestHead),$headMismatch);
        privateWrite($journalRoot.'/partial.journal',$encrypted.'AAAA');
        $partial=new IsolatedErasureJournal($journalRoot.'/partial.journal',$journalKey,$scope);
        expectRejected(fn()=>$partial->current($latestHead),'Incomplete journal record. Restore remains quarantined.');
        expectRejected(fn()=>$partial->append($bytes,$latestHead),'Incomplete journal record. Restore remains quarantined.');
        $raw=base64_decode($lines[1],true);
        $raw[strlen($raw)-1]=chr(ord($raw[strlen($raw)-1])^1);
        privateWrite($journalRoot.'/tampered.journal',$lines[0]."\n".base64_encode($raw)."\n");
        $tampered=new IsolatedErasureJournal($journalRoot.'/tampered.journal',$journalKey,$scope);
        expectRejected(fn()=>$tampered->current($latestHead),'Invalid journal authentication.');
        $wrongKey=new IsolatedErasureJournal($journalPath,str_repeat("\0",SODIUM_CRYPTO_SECRETBOX_KEYBYTES),$scope);
        expectRejected(fn()=>$wrongKey->current($latestHead),'Invalid journal authentication.');
        expectRejected(fn()=>$journal->current($intent),$headMismatch);
        publishRestoreHead($headPath,$latestHead);
        privateWrite($checkpoint,$bytes);
        privateWrite($digestPath,hash('sha256',$bytes));
        $nativeComplete=nativeRestore('complete',$nativeScope,$nativeJournal,$nativeHead,[
            '--expected-head'=>$nativeIntent['head']['digest'],
        ]);
        ensureRestore($nativeComplete['head']['sequence']===3&&$nativeComplete['tombstones']===2,'Native tombstone seal mismatch.');
        privateWrite($nativeReceipt,json_encode(['pre'=>$nativeBaseline['checkpoint_sha256'],'stale'=>$nativeBaseline['head']['digest'],
            'latest'=>$nativeComplete['head']['digest']],JSON_THROW_ON_ERROR));
        echo "Native Artisan baseline, erasure intent, no-deletion rejection and authenticated tombstone seal PASS.\n";
        echo "Actual erasure, account deletion, consent withdrawal, encrypted journal intent, retry, stale head, tamper and partial-record quarantine PASS.\n";
    } else {
        $journalKey=file_get_contents($keyPath);
        $independentHead=json_decode(file_get_contents($headPath),true,4,JSON_THROW_ON_ERROR);
        $journal=new IsolatedErasureJournal($journalPath,$journalKey,$scope);
        $bytes=$journal->current($independentHead);
        ensureRestore($bytes===file_get_contents($checkpoint),'Journal differs from independent source checkpoint.');
        $digest=file_get_contents($digestPath);
        ensureRestore(is_string($bytes)&&is_string($digest),'Missing independent checkpoint.');
        // The workflow restored the real older MariaDB SQL dump. Prove it resurrected
        // all three prior rows before the reconciliation, while still quarantined.
        ensureRestore(fullInventoryRestore($f['full_inventory'])===$f['full_inventory'],'Full source/restore inventory mismatch.');
        $badPin=$f['full_inventory'];
        $badPin['table_list_sha256']=str_repeat('f',64);
        expectRejected(fn()=>fullInventoryRestore($badPin),'Database table inventory differs from the independent pin.');
        $badPin=$f['full_inventory'];
        $badPin['inventory_sha256']=str_repeat('f',64);
        expectRejected(fn()=>fullInventoryRestore($badPin),'Restored database inventory differs from source. Keep quarantined.');
        // Alter an unrelated actual restored table, not a playtime counter.
        $originalUser=(array) DB::table('users')->where('id',$ids['catalog'])->first(['name','updated_at']);
        DB::table('users')->where('id',$ids['catalog'])->update(['name'=>'ci-restore-647-inventory-tamper']);
        expectRejected(fn()=>fullInventoryRestore($f['full_inventory']),'Restored database inventory differs from source. Keep quarantined.');
        DB::table('users')->where('id',$ids['catalog'])->update($originalUser);
        ensureRestore(fullInventoryRestore($f['full_inventory'])===$f['full_inventory'],'Restored inventory did not return to exact baseline.');
        echo "Full MariaDB source/restore schema, table checksums and row counts match; wrong pins and unrelated data tamper rejected PASS.\n";
        $before=stateRestore($tables);
        $beforeUsers=DB::table('users')->orderBy('id')->get(['id','banned_at'])->map(fn($row)=>(array)$row)->all();
        $changedSuspension=file_get_contents($suspensionCheckpoint);
        $changedDigest=file_get_contents($suspensionDigest);
        ensureRestore(is_string($changedSuspension)&&is_string($changedDigest),'Missing synthetic suspension evidence.');
        expectRejected(fn()=>$barrier->reconcile($changedSuspension,$changedDigest,$scope),
            'Suspension differs from current evidence. Restore remains quarantined.');
        ensureRestore(stateRestore($tables)===$before,'Suspension mismatch changed restored data.');
        $unbanned=json_decode($bytes,true,8,JSON_THROW_ON_ERROR);
        foreach ($unbanned['accounts'] as &$row) {
            if ($row['id']===$ids['catalog']) $row['suspended']=false;
        }
        unset($row);
        $unbanned=json_encode($unbanned,JSON_THROW_ON_ERROR);
        expectRejected(fn()=>$barrier->reconcile($unbanned,hash('sha256',$unbanned),$scope),
            'Suspension differs from current evidence. Restore remains quarantined.');
        $old=$barrier->capture($scope);
        ensureRestore($old!==$bytes,'Older dump did not roll back checkpoint metadata.');
        $invalidDigest='Missing or invalid independently trusted checkpoint.';
        $divergence='Divergent identity or stale checkpoint. Restore remains quarantined.';
        expectRejected(fn()=>$barrier->reconcile('',$digest,$scope),$invalidDigest);
        expectRejected(fn()=>$barrier->reconcile($old,$digest,$scope),$invalidDigest);
        expectRejected(fn()=>$barrier->reconcile($bytes.' ',$digest,$scope),$invalidDigest);
        expectRejected(fn()=>$barrier->reconcile($bytes,$digest,'wrong-scope'),'Invalid checkpoint scope or version.');
        expectRejected(fn()=>$barrier->reconcile('{',hash('sha256','{'),$scope),'Invalid checkpoint format.');
        $duplicate=json_decode($bytes,true,8,JSON_THROW_ON_ERROR);
        $duplicate['accounts'][]=$duplicate['accounts'][0];
        $duplicate=json_encode($duplicate,JSON_THROW_ON_ERROR);
        expectRejected(fn()=>$barrier->reconcile($duplicate,hash('sha256',$duplicate),$scope),'Invalid checkpoint account record.');
        $invalid=json_decode($bytes,true,8,JSON_THROW_ON_ERROR);
        // Divergence on a later account must roll back earlier erasure writes.
        foreach ($invalid['accounts'] as &$row) {
            if ($row['id']===$ids['preserved']) $row['identity']=str_repeat('f',64);
        }
        unset($row);
        $invalid=json_encode($invalid,JSON_THROW_ON_ERROR);
        expectRejected(fn()=>$barrier->reconcile($invalid,hash('sha256',$invalid),$scope),$divergence);
        $stale=json_decode($bytes,true,8,JSON_THROW_ON_ERROR);
        foreach ($stale['accounts'] as &$row) {
            if ($row['id']===$ids['preserved']) $row['consent_revision']=0;
        }
        unset($row);
        $stale=json_encode($stale,JSON_THROW_ON_ERROR);
        expectRejected(fn()=>$barrier->reconcile($stale,hash('sha256',$stale),$scope),$divergence);
        ensureRestore(stateRestore($tables)===$before,'Failed checkpoint changed restored data.');

        $nativePins=json_decode(file_get_contents($nativeReceipt),true,4,JSON_THROW_ON_ERROR);
        nativeRestore('reapply',$nativeScope,$nativeJournal,$nativeHead,[
            '--expected-head'=>$nativePins['stale'],'--restored-checkpoint'=>$nativePins['pre'],
        ],false);
        nativeRestore('reapply',$nativeScope,$nativeJournal,$nativeHead,[
            '--expected-head'=>$nativePins['latest'],'--restored-checkpoint'=>str_repeat('f',64),
        ],false);
        // A caller-supplied pin matching a different actual database is not
        // proof of ancestry in the authenticated journal. Change only a
        // synthetic consent revision and supply its exact checkpoint digest.
        $originalRevision=(int)DB::table('playtime_community_consents')->where('user_id',$ids['preserved'])->value('revision');
        DB::table('playtime_community_consents')->where('user_id',$ids['preserved'])->update(['revision'=>$originalRevision+1]);
        $unrelatedPin=hash('sha256',$barrier->capture($nativeScope));
        $unrelatedState=stateRestore($tables);
        nativeRestore('reapply',$nativeScope,$nativeJournal,$nativeHead,[
            '--expected-head'=>$nativePins['latest'],'--restored-checkpoint'=>$unrelatedPin,
        ],false);
        ensureRestore(stateRestore($tables)===$unrelatedState,'Unrelated checkpoint rejection mutated restored data.');
        DB::table('playtime_community_consents')->where('user_id',$ids['preserved'])->update(['revision'=>$originalRevision]);
        ensureRestore(stateRestore($tables)===$before,'Failed native restore command changed restored rows.');
        $receipt=nativeRestore('reapply',$nativeScope,$nativeJournal,$nativeHead,[
            '--expected-head'=>$nativePins['latest'],'--restored-checkpoint'=>$nativePins['pre'],
        ]);
        unset($receipt['phase']);
        ensureRestore($receipt===['purged_accounts'=>2,'missing_accounts'=>1,'preserved_accounts'=>2,
            'revoked_consents'=>2,'closed_sessions'=>1,'promotion_authorized'=>false],'Unexpected restore reconciliation receipt.');
        noTimeRestore($ids['erased']);noTimeRestore($ids['deleted']);
        ensureRestore(DB::table('users')->count()===4,'Account deletion outside the playtime scope was attempted.');
        ensureRestore(DB::table('users')->orderBy('id')->get(['id','banned_at'])->map(fn($row)=>(array)$row)->all()===$beforeUsers,
            'Restored account suspension state was changed.');
        ensureRestore(DB::table('play_sessions')->count()===1 && DB::table('play_session_credits')->count()===1
            && DB::table('user_manual_playtimes')->count()===1,'Restore left erased records or removed unrelated history.');
        $remaining=DB::table('play_sessions')->where('user_id',$ids['preserved'])->first();
        ensureRestore($remaining && $remaining->state==='superseded' && (int)$remaining->seconds===15
            && (int)$remaining->last_sequence===1 && $remaining->session_key===$f['key'],'Unrelated session changed or could still accrue time.');
        $credit=DB::table('play_session_credits')->where('session_id',$remaining->id)->first();
        ensureRestore($credit && (int)$credit->sequence===1 && (int)$credit->end_epoch-(int)$credit->start_epoch===15,'Unrelated credit changed.');
        ensureRestore((int)DB::table('user_manual_playtimes')->where('user_id',$ids['preserved'])->value('seconds')===222,'Unrelated manual time changed.');
        ensureRestore(!DB::table('playtime_community_consents')->where('enabled',true)->exists()
            && !DB::table('playtime_community_consents')->where('user_id',$ids['deleted'])->exists(),'Old consent resurrected.');
        ensureRestore((int)DB::table('playtime_community_consents')->where('user_id',$ids['preserved'])->value('revision')===3,'Latest withdrawal revision lost.');
        ensureRestore((int)DB::table('playtime_generations')->where('user_id',$ids['erased'])->value('generation')===2
            && (int)DB::table('playtime_generations')->where('user_id',$ids['preserved'])->value('generation')===1,'Replay barrier rolled back.');
        $after=stateRestore($tables);
        expectRejected(fn()=>$barrier->reconcile($bytes,$digest,$scope),$divergence);
        nativeRestore('reapply',$nativeScope,$nativeJournal,$nativeHead,[
            '--expected-head'=>$nativePins['latest'],'--restored-checkpoint'=>$nativePins['pre'],
        ],false);
        echo "Native Artisan reapply, stale head, wrong or unrelated restore pin and duplicate replay rejection PASS.\n";
        expectConflict(fn()=>$sessions->start($erased,$f['game']['game'],$f['game']['file'],$f['key'],0));
        expectConflict(fn()=>$sessions->start($erased,$f['game']['game'],$f['game']['file'],$f['key'],1));
        expectConflict(fn()=>$manual->replace($erased,$f['game']['game'],['seconds'=>111,'revision'=>0],1));
        expectConflict(fn()=>$sessions->event($preserved,$f['key'],2,'heartbeat',0,$f['game']['file']));
        expectConflict(fn()=>$consent->replace($preserved,true,2,CommunityPlaytimeConsent::POLICY_VERSION,0));
        ensureRestore(stateRestore($tables)===$after,'Stale request or repeated reconciliation mutated rows.');
        echo "Actual older MariaDB SQL restore: erased sessions, manual time and credit cascade absent, unrelated exact 15-second history retained, consent withdrawn, replay denied, invalid evidence atomic, suspension drift quarantined, promotion blocked PASS.\n";
    }
} else {
    throw new RuntimeException('Unknown restore fixture mode.');
}
