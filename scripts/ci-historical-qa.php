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
// Laravel's console renderer can otherwise return exit 0 for an uncaught
// exception in this standalone entrypoint. Fail closed without row values.
set_exception_handler(static function (\Throwable $error): void {
    fwrite(STDERR,'Historical fixture failed at '.basename($error->getFile()).':'.$error->getLine()."\n");
    exit(1);
});

use App\Services\HistoricalQaInventory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\ArchiveFixtures;
use Tests\Support\HistoricalQaFixtures;

function requireHistorical(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
requireHistorical($app->environment('testing') && config('database.default')==='mysql'
    && config('session.isolated')===true && !config('oidc.enabled'), 'Unsafe browser fixture environment.');
foreach (['mysql','tracker','testing'] as $name) {
    $connection=config('database.connections.'.$name);
    requireHistorical($connection['host']==='127.0.0.1' && $connection['database']==='rmarchiv_test'
        && $connection['username']==='rmarchiv_test', 'Unsafe browser fixture database.');
}
$path=rtrim((string)getenv('RUNNER_TEMP'),'/').'/rm-historical-qa.json';
$mode=$argv[1]??'';
requireHistorical($mode==='backup-inventory' || (string)(getenv('DB_PORT')?:'3306')==='3306',
    'Only read-only backup inventory may use the isolated restore service.');
function commandPreview(int $owner): array
{
    $exit=Artisan::call('qa:historical-fixtures',['owner'=>(string)$owner]);
    $output=Artisan::output();
    requireHistorical($exit===0,'Historical preview failed: '.trim($output));
    return json_decode($output,true,512,JSON_THROW_ON_ERROR);
}
function commandApply(int $owner, string $digest): void
{
    requireHistorical(Artisan::call('qa:historical-fixtures',['owner'=>(string)$owner,'--force'=>true,'--expect'=>$digest])===0,
        'Historical apply failed: '.trim(Artisan::output()));
}
function byteProof(array $config): array
{
    $storage=Storage::disk('local');
    $hashes=[];
    foreach (DB::table('games_files')->whereIn('id',HistoricalQaInventory::FILES)->orderBy('id')->get() as $row) {
        $hashes[$row->id]=$storage->exists($row->filename)?hash('sha256',$storage->get($row->filename)):null;
        $expected=(int)$row->id===5119?null:$config['hashes'][$row->id];
        requireHistorical($hashes[$row->id]===$expected,'Historical file bytes differ.');
    }
    $public=DB::table('games_files')->where('id',$config['publicFile'])->first();
    requireHistorical($public!==null && $storage->exists($public->filename),'Public reference bytes missing.');
    $hashes['public']=hash('sha256',$storage->get($public->filename));
    foreach (DB::table('screenshots')->whereIn('id',[18673,18674,18675])->orderBy('id')->get() as $row) {
        $hashes['s'.$row->id]=hash('sha256',$storage->get($row->filename));
    }
    requireHistorical(count($hashes)===9,'Historical byte inventory incomplete.');
    return $hashes;
}

// Compare non-QA reference rows immediately around the isolated transaction.
function publicReferenceProof(array $config): string
{
    $gameIds=[$config['publicGame'],$config['publicRelated']];
    $rows=[
        DB::table('games')->whereIn('id',$gameIds)->orderBy('id')->get()->all(),
        DB::table('games_files')->whereIn('game_id',$gameIds)->orderBy('id')->get()->all(),
        DB::table('developer')->where('id',$config['publicDeveloper'])->get()->all(),
        DB::table('games_developer')->whereIn('game_id',$gameIds)->orderBy('id')->get()->all(),
        DB::table('screenshots')->whereIn('game_id',$gameIds)->orderBy('id')->get()->all(),
    ];
    requireHistorical(count($rows[0])===2 && count($rows[1])===2 && count($rows[2])===1
        && count($rows[3])===1 && count($rows[4])===1,'Public reference inventory incomplete.');
    return hash('sha256',serialize($rows));
}

if ($mode==='setup') {
    // Dedicated disposable CI database. Never the DEV instance or storage.
    requireHistorical(!file_exists($path),'Existing historical CI configuration.');
    requireHistorical(Artisan::call('migrate:fresh',['--force'=>true])===0,'Disposable database rebuild failed.');
    requireHistorical(!DB::table('users')->exists(),'Expected empty synthetic database.');
    $owner=ArchiveFixtures::account('ci-historical-owner','owner');
    $ordinary=ArchiveFixtures::account('ci-historical-roleless','member');
    DB::table('user_role_user')->where('user_id',$ordinary->id)->delete();
    requireHistorical($ordinary->roles()->count()===0,'Roleless ordinary account proof missing.');
    $member=ArchiveFixtures::account('ci-historical-member');
    $admin=ArchiveFixtures::account('ci-historical-admin','admin');
    DB::table('user_settings')->whereIn('user_id',[$owner->id,$member->id,$admin->id])->update(['language'=>'']);
    $role=DB::table('user_roles')->where('name','owner')->value('id');
    foreach (['admin-games','create-games','create-game-screenshots','create-game-comments','create-shoutbox'] as $permission) {
        $id=DB::table('user_permissions')->where('name',$permission)->value('id')
            ?: DB::table('user_permissions')->insertGetId(['name'=>$permission]);
        DB::table('user_permission_role')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$id]);
    }
    $fixture=HistoricalQaFixtures::seed($owner,true);
    $config=$fixture+['ownerId'=>$owner->id,'owner'=>'ci-historical-owner@example.invalid',
        'member'=>'ci-historical-member@example.invalid','admin'=>'ci-historical-admin@example.invalid','password'=>'fixture-password-not-for-deployment'];
    $config['bytes']=byteProof($config);
    $preview=commandPreview($owner->id);
    requireHistorical($preview['changes']===['games'=>2,'developers'=>2],'Expected historical unclassified baseline.');
    $previous=umask(0077);
    try {
        $fp=fopen($path,'xb');
        requireHistorical(is_resource($fp),'Cannot exclusively create fixture configuration.');
        $data=json_encode($config,JSON_THROW_ON_ERROR);
        requireHistorical(fwrite($fp,$data)===strlen($data) && fflush($fp),'Cannot write fixture configuration.');
        fclose($fp);
    } finally { umask($previous); }
    echo "Historical exact synthetic baseline and bytes ready.\n";
} elseif ($mode==='backup-inventory') {
    $config=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $expected=$argv[2]??'';
    requireHistorical(preg_match('/\A[a-f0-9]{64}\z/',$expected)===1,'Expected verified isolated server identity.');
    requireHistorical(in_array((string)(getenv('DB_PORT')?:'3306'),['3306','3307'],true),'Unexpected CI database port.');
    $exit=Artisan::call('qa:historical-fixtures',['owner'=>(string)$config['ownerId'],
        '--backup-inventory'=>true,'--expected-database'=>'rmarchiv_test','--expected-server'=>$expected]);
    $output=Artisan::output();
    requireHistorical($exit===0,'Historical backup inventory failed: '.trim($output));
    json_decode($output,true,512,JSON_THROW_ON_ERROR);
    echo $output;
} elseif ($mode==='rollback-rehearsal') {
    $config=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $owner=(int)$config['ownerId'];
    $before=commandPreview($owner);
    $identity=$argv[2]??'';
    $rolledBack=false;
    try {
        DB::transaction(function () use ($owner,$identity) {
            $inventory=app(\App\Services\HistoricalQaInventory::class);
            $backup=app(\App\Services\HistoricalQaBackupInventory::class);
            $server=$backup->identify('rmarchiv_test',$identity);
            $preview=$inventory->inspect($owner,true);
            $backup->capture($owner,$preview,$server);
            requireHistorical(DB::connection()->getPdo()->inTransaction(),'Preflight implicitly committed.');
            $after=app(\App\Services\HistoricalQaTransfer::class)->applyLocked($owner,$preview);
            $backup->capture($owner,$after,$server,true);
            requireHistorical(DB::connection()->getPdo()->inTransaction(),'Postflight implicitly committed.');
            throw new \DomainException('intentional isolated rollback proof');
        },1);
    } catch (\DomainException $error) {
        requireHistorical($error->getMessage()==='intentional isolated rollback proof','Rollback failed before intentional abort.');
        $rolledBack=true;
    }
    requireHistorical($rolledBack && commandPreview($owner)===$before
        && DB::table('internal_qa_audit')->count()===0 && DB::table('internal_qa_developer_audit')->count()===0
        && byteProof($config)===$config['bytes'],'Post-mutation rollback did not restore the exact historical baseline.');
    echo "Historical rollback PASS: full inventory checks within transaction, deliberate post-mutation abort, no classifications or audits committed.\n";
} elseif ($mode==='apply') {
    $config=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    $owner=(int)$config['ownerId'];
    $before=commandPreview($owner);
    requireHistorical($before['changes']===['games'=>2,'developers'=>2],'Unexpected historical baseline.');
    requireHistorical(byteProof($config)===$config['bytes'],'Bytes changed before classification.');
    $publicBefore=publicReferenceProof($config);
    $directory=$argv[2]??'';
    $server=$argv[3]??'';
    $revision=$argv[4]??'';
    $pin=$argv[5]??'';
    requireHistorical($revision===getenv('GITHUB_SHA'),'Verified CI revision required.');
    requireHistorical(Artisan::call('qa:transfer-historical-dev',['directory'=>$directory,
        '--expected-source'=>$server,'--expected-database'=>'rmarchiv_test','--expected-revision'=>$revision,
        '--receipt-sha256'=>$pin,'--expect'=>$before['digest'],'--approval'=>'617-2026-12-07T00:45:00+01:00'])===1,
        'DEV transfer command must refuse the synthetic CI environment.');
    $verified=app(\App\Services\VerifiedHistoricalQaTransfer::class);
    $applied=$verified->execute($directory,'rmarchiv_test',$server,$owner,$revision,$pin,$before['digest']);
    requireHistorical($applied['mode']==='verified-apply' && $applied['changes']===['games'=>2,'developers'=>2]
        && $applied['roles']===4,'Verified transfer did not pass the full transaction and role proof.');
    $after=commandPreview($owner);
    requireHistorical(hash_equals($publicBefore,publicReferenceProof($config)),'Public reference rows changed during transfer.');
    requireHistorical($after['changes']===['games'=>0,'developers'=>0]
        && hash_equals($before['preserved_digest'],$after['preserved_digest']), 'Historical transfer did not preserve data.');
    $repeated=$verified->execute($directory,'rmarchiv_test',$server,$owner,$revision,$pin,$after['digest'],$applied['state_digest']);
    requireHistorical($repeated['mode']==='verified-no-op' && $repeated['changes']===['games'=>0,'developers'=>0]
        && $repeated['after_digest']===$applied['after_digest'] && $repeated['state_digest']===$applied['state_digest']
        && $repeated['roles']===4,'Verified repeat was not an exact no-op.');
    requireHistorical(DB::table('internal_qa_audit')->count()===2 && DB::table('internal_qa_developer_audit')->count()===2
        && byteProof($config)===$config['bytes'],'Historical idempotence or byte preservation failed.');
    $gameAudit=DB::table('internal_qa_audit')->where('old_value',0)->where('new_value',1)->orderBy('game_id')->pluck('game_id')->map(fn ($id)=>(int)$id)->all();
    $developerAudit=DB::table('internal_qa_developer_audit')->where('old_value',0)->where('new_value',1)->orderBy('developer_id')->pluck('developer_id')->map(fn ($id)=>(int)$id)->all();
    requireHistorical($gameAudit===array_keys(HistoricalQaInventory::GAMES)
        && $developerAudit===array_keys(HistoricalQaInventory::DEVELOPERS)
        && hash_equals($publicBefore,publicReferenceProof($config)), 'Exact audit identities or unchanged public reference proof failed.');
    echo "Historical verified transfer PASS: full table and non-target row inventories, four role scopes, exact two game and two developer audits, repeat no-op, bytes and public reference rows identical.\n";
} elseif ($mode==='verify') {
    $config=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
    requireHistorical(byteProof($config)===$config['bytes'],'Historical original bytes changed.');
    requireHistorical(DB::table('games')->whereIn('id',array_keys(HistoricalQaInventory::GAMES))->where('internal_qa',1)->count()===2
        && DB::table('developer')->whereIn('id',array_keys(HistoricalQaInventory::DEVELOPERS))->where('internal_qa',1)->count()===2
        && DB::table('internal_qa_audit')->count()===2 && DB::table('internal_qa_developer_audit')->count()===2
        && DB::table('games')->where('id',$config['publicGame'])->where('internal_qa',0)->exists(),
        'Classification or unrelated public fixture changed.');
    requireHistorical(DB::table('user_lists')->where('id',15)->where('is_public',0)
        ->where('title','RMArchiv-QA-TEST-589 COLLECTION (synthetic)')->where('desc_md','Original synthetic collection description')->exists()
        && DB::table('shoutbox')->where('id',3381)->exists()
        && DB::table('user_list_items')->where('list_id',15)->count()===2,
        'Historical rows were lost or published.');
    $owner=(int)$config['ownerId'];
    requireHistorical(DB::table('user_game_states')->where('user_id',$owner)->where('game_id',3795)->where('status','playing')
        ->where('favorite',1)->where('note','Historical private note fixture')->exists()
        && DB::table('user_game_states')->count()===1,'Library baseline not restored.');
    requireHistorical(DB::table('user_manual_playtimes')->where('user_id',$owner)->where('game_id',3795)->where('seconds',0)->exists(),
        'Manual time baseline not restored.');
    requireHistorical(DB::table('user_list_items')->where('list_id',15)->orderByRaw('COALESCE(position,id)')->pluck('content_id')->map(fn ($id)=>(int)$id)->all()===[3794,3795],
        'Collection order not restored.');
    requireHistorical(DB::table('user_download_log')->whereIn('gamefile_id',HistoricalQaInventory::FILES)->count()===10,
        'Expected exactly one isolated QA download in addition to nine historical receipts.');
    unlink($path);
    echo "Historical browser postconditions PASS: original archive bytes, classifications, public reference, private collection and shout retained.\n";
} else throw new RuntimeException('Expected setup, backup-inventory, rollback-rehearsal, apply or verify.');
