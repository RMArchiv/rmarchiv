<?php

declare(strict_types=1);

if (getenv('GITHUB_ACTIONS')!=='true' || getenv('RMARCHIV_TEST_ISOLATED')!=='1'
    || getenv('DB_HOST')!=='127.0.0.1' || getenv('DB_DATABASE')!=='rmarchiv_test'
    || getenv('DB_USERNAME')!=='rmarchiv_test' || !getenv('RUNNER_TEMP')) {
    exit(1);
}
require dirname(__DIR__).'/tests/bootstrap.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Services\DatabaseBackup;
use App\Services\HistoricalMediaBackup;
use App\Services\HistoricalMediaBindings;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$stage='context';
$policyRoot=null;$recoveryRoot=null;
$dir=null;$target=null;$id=null;$oldId=null;$exceptionId=null;$source=null;$created=false;$exit=0;
function backupCheck(bool $ok): void {
    if (!$ok) throw new RuntimeException('Isolated database backup check failed.');
}
try {
    backupCheck($app->environment('testing') && config('database.default')==='mysql' && config('app.debug')===false);
    $source=DB::connection('mysql');
    backupCheck($source->getConfig('host')==='127.0.0.1' && (int)$source->getConfig('port')===3306
        && $source->getDatabaseName()==='rmarchiv_test' && $source->getConfig('username')==='rmarchiv_test');
    $service=app(DatabaseBackup::class);
    backupCheck($service->inventory($source)===['tables'=>[],'engines'=>[],'objects'=>0]);
    $c=$source->getConfig();$c['port']=3307;$c['database']='rmarchiv_backup_restore';
    config(['database.connections.backup_restore_ci'=>$c]);unset($c);
    $target=DB::connection('backup_restore_ci');
    backupCheck($target->selectOne('SELECT DATABASE() AS db')->db==='rmarchiv_backup_restore'
        && $target->selectOne('SELECT @@hostname AS host')->host!==$source->selectOne('SELECT @@hostname AS host')->host
        && $service->inventory($target)===['tables'=>[],'engines'=>[],'objects'=>0]);
    DB::purge('backup_restore_ci');
    $target=null;
    // The disposable workflow provisions the same default path as the DEV mount.
    // Never override it here: actual db:backup must use the configured default.
    $configured=(string)config('database_backup.directory');
    backupCheck($configured==='/var/lib/rmarchiv/db-backups'
        && DatabaseBackup::privateDirectory($configured)===$configured
        && count(scandir($configured))===2);
    $dir=$configured;
    // Private synthetic policy only, entirely separate from application storage.
    $policyRoot=getenv('RUNNER_TEMP').'/.historical-policy-'.bin2hex(random_bytes(16));
    $recoveryRoot=$policyRoot.'-recovery';
    config(['filesystems.disks.historical_media_policy.root'=>$policyRoot,
        'database_backup.retention_days'=>30]);
    $registry=app(HistoricalMediaBindings::class);
    $fixture=[hash('sha256','synthetic-private.png')=>['kind'=>'message','context_id'=>123,
        'identity'=>hash('sha256','synthetic-context')]];
    backupCheck($registry->publish($fixture));
    $image=imagecreatetruecolor(2,2);
    backupCheck($image!==false);
    ob_start();
    imagepng($image);
    $copyBytes=ob_get_clean();
    $identity=hash('sha256','synthetic-mixed-message-context');
    $sourceKey=hash('sha256','synthetic-public.png');
    $copyKey=hash('sha256','historical-message-copy-v1:'.$identity.':'.$sourceKey);
    $copyBinding=['kind'=>'message_copy','context_id'=>321,'identity'=>$identity,
        'source_key'=>$sourceKey,'mime'=>'image/png','bytes'=>base64_encode($copyBytes)];
    backupCheck($registry->addMessageCopy($copyKey,$copyBinding));
    backupCheck(!$registry->addMessageCopy($copyKey,$copyBinding));
    $fixture+=[$copyKey=>$copyBinding];
    $policyPin=hash('sha256',$registry->snapshot());
    $stage='synthetic mixed-engine refusal';
    $source->statement('CREATE TABLE backup_probe (id INT PRIMARY KEY, payload VARBINARY(1024) NOT NULL) ENGINE=InnoDB');
    $created=true;
    // Minimal pre-restore credential schema, exclusively synthetic.
    $source->statement('CREATE TABLE users (id INT PRIMARY KEY, backup_token_hash VARCHAR(64) NULL, backup_token_created_at TIMESTAMP NULL, backup_token_last_used_at TIMESTAMP NULL) ENGINE=InnoDB');
    $source->statement('CREATE TABLE backup_restore_epoch (id TINYINT UNSIGNED PRIMARY KEY, epoch VARCHAR(64) NULL, cleared_at TIMESTAMP NULL) ENGINE=InnoDB');
    $oldEpoch=bin2hex(random_bytes(32));
    $oldHash=hash('sha256',random_bytes(32));
    $source->table('backup_restore_epoch')->insert(['id'=>1,'epoch'=>$oldEpoch,'cleared_at'=>now()]);
    $source->table('users')->insert(['id'=>1,'backup_token_hash'=>$oldHash,'backup_token_created_at'=>now(),'backup_token_last_used_at'=>now()]);
    $source->statement('CREATE TABLE backup_nontransactional (id INT PRIMARY KEY) ENGINE=MyISAM');
    $bytes=random_bytes(1024);
    $source->table('backup_probe')->insert(['id'=>1,'payload'=>$bytes]);
    backupCheck(Artisan::call('db:backup',['--row-counts'=>true])===1);
    backupCheck(Artisan::call('db:backup')===1);
    $refusal=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    backupCheck($refusal['backup_created']===false && $refusal['engines']===['InnoDB'=>3,'MyISAM'=>1]
        && count(scandir($dir))===2);
    backupCheck(Artisan::call('db:backup',['--preconversion-myisam'=>true])===1);
    $source->statement('DROP TABLE backup_nontransactional');
    backupCheck(Artisan::call('db:backup',['--row-counts'=>true])===0);
    $counts=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    backupCheck($counts['rows']===['backup_probe'=>1,'backup_restore_epoch'=>1,'users'=>1]
        && $counts['total_rows']===3 && $counts['tables']===3
        && $counts['schema_sha256']===$service->schemaPin($source,array_keys($counts['rows']))
        && $source->transactionLevel()===0);
    backupCheck(Artisan::call('db:backup',['--row-counts'=>true,'--prune'=>true])===1);
    echo "Mixed-engine backup refused without artifact; read-only exact row inventory and incompatible option refused PASS.\n";
    $stage='explicit first pre-conversion exception';
    backupCheck(Artisan::call('db:backup',['--preconversion-myisam'=>true])===1);
    foreach (['player_file_gamefile_rel','player_file_hashes'] as $table) {
        $source->statement('CREATE TABLE '.$table.' (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, label VARCHAR(384) NOT NULL, payload VARBINARY(1024) NOT NULL, KEY legacy_prefix (label(191))) ENGINE=MyISAM DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_unicode_ci');
        $source->table($table)->insert(['id'=>1,'label'=>'synthetic','payload'=>$bytes]);
    }
    backupCheck(Artisan::call('db:backup')===1);
    backupCheck(Artisan::call('db:backup',['--preconversion-myisam'=>true])===0);
    $exception=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    $exceptionId=$exception['id'];
    backupCheck($exception['consistency']==='single-transaction-innodb-myisam-assumed-static'
        && $exception['myisam_consistency_guaranteed']===false && $exception['global_read_lock']===false
        && $exception['tables']===5 && $exception['verified']===true
        && array_column($exception['nontransactional_tables'],'table')===['player_file_gamefile_rel','player_file_hashes']
        && array_column($exception['nontransactional_tables'],'rows')===[1,1]);
    backupCheck(Artisan::call('db:backup',['--verify'=>$exceptionId])===0);
    backupCheck(json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR)===$exception);
    backupCheck(Artisan::call('db:backup',['--preconversion-myisam'=>true])===1
        && Artisan::call('db:backup',['--preconversion-myisam'=>true,'--verify'=>$exceptionId])===1);
    $exceptionManifest=$dir.'/'.$exceptionId.'/manifest.json';
    $originalManifest=file_get_contents($exceptionManifest);
    $modified=json_decode($originalManifest,true,512,JSON_THROW_ON_ERROR);
    $modified['myisam_consistency_guaranteed']=true;
    backupCheck(file_put_contents($exceptionManifest,json_encode($modified,JSON_THROW_ON_ERROR))!==false);
    backupCheck(Artisan::call('db:backup',['--verify'=>$exceptionId])===1);
    backupCheck(file_put_contents($exceptionManifest,$originalManifest)!==false);
    backupCheck(Artisan::call('db:backup',['--verify'=>$exceptionId,'--restore-check'=>true])===1);
    backupCheck(Artisan::call('db:backup',['--verify'=>$exceptionId])===0);
    echo "Explicit first pre-conversion backup, warning preserved on verify, repeat and false consistency claim refused PASS.\n";
    $stage='versioned legacy engine conversion';
    $migration=require dirname(__DIR__).'/database/migrations/2026_12_09_003800_convert_legacy_player_tables_to_innodb.php';
    ob_start();
    try {$migration->up();} finally {$conversionOutput=ob_get_clean();}
    $conversion=json_decode(trim($conversionOutput),true,512,JSON_THROW_ON_ERROR);
    backupCheck($conversion['state']==='converted'
        && $service->inventory($source)['engines']===['InnoDB'=>5]);
    foreach (['player_file_gamefile_rel','player_file_hashes'] as $table) {
        $r=$conversion['tables'][$table];
        backupCheck($r['before_rows']===1 && $r['after_rows']===1 && $r['btree_indexes']===2
            && $r['columns_indexes_content_unchanged']===true
            && hash_equals($bytes,$source->table($table)->where('id',1)->value('payload')));
    }
    $source->beginTransaction();
    try {
        $source->table('player_file_hashes')->insert(['id'=>2,'label'=>'rollback','payload'=>$bytes]);
    } finally {$source->rollBack();}
    backupCheck($source->table('player_file_hashes')->count()===1);
    backupCheck(app(\App\Services\PlayerInnoDBConversion::class)->run($source)===['state'=>'already-innodb']);
    foreach (['player_file_gamefile_rel','player_file_hashes'] as $table) $source->statement('DROP TABLE '.$table);
    echo "Versioned MyISAM conversion, exact rows, columns, prefix indexes, binary content and InnoDB rollback PASS.\n";
    $stage='actual dump and manifest';
    backupCheck(Artisan::call('db:backup')===0);
    $m=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    $id=$m['id'];
    backupCheck($m['database']==='rmarchiv_test' && $m['tables']===3 && $m['verified']===true
        && $m['isolated_restore_verified']===false && $m['bytes']>0 && $m['version']===2
        && $m['historical_media_policy_verified']===true && $m['historical_media_policy']['bindings']===2
        && hash_equals($policyPin,$m['historical_media_policy']['sha256']));
    $sidecar=$dir.'/'.$id.'/'.HistoricalMediaBackup::FILE;
    backupCheck(hash_equals($policyPin,hash_file('sha256',$sidecar)) && (fileperms($sidecar)&0777)===0600);
    $stage='policy backup recovery and refusal';
    $sidecarBytes=file_get_contents($sidecar);
    backupCheck(file_put_contents($sidecar,$sidecarBytes.'x')===strlen($sidecarBytes)+1);
    backupCheck(Artisan::call('db:backup',['--verify'=>$id])===1);
    backupCheck(file_put_contents($sidecar,$sidecarBytes)===strlen($sidecarBytes));
    $sameSizeTamper=str_replace('"context_id":123','"context_id":124',$sidecarBytes);
    backupCheck($sameSizeTamper!==$sidecarBytes && strlen($sameSizeTamper)===strlen($sidecarBytes));
    backupCheck(file_put_contents($sidecar,$sameSizeTamper)===strlen($sidecarBytes));
    backupCheck(Artisan::call('db:backup',['--verify'=>$id])===1);
    backupCheck(file_put_contents($sidecar,$sidecarBytes)===strlen($sidecarBytes));
    config(['filesystems.disks.historical_media_policy.root'=>$recoveryRoot]);
    try {
        $recovery=['--verify'=>$id,'--restore-media-registry'=>true];
        backupCheck(Artisan::call('db:backup',$recovery)===1);
        backupCheck(Artisan::call('db:backup',$recovery+['--registry-sha256'=>str_repeat('0',64)])===1);
        backupCheck(!file_exists($recoveryRoot));
        backupCheck(Artisan::call('db:backup',$recovery+['--registry-sha256'=>$policyPin])===0);
        backupCheck(json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR)
            ===['registry_verified'=>true,'registry_created'=>true,'promotion_authorized'=>false]);
        backupCheck(hash_equals($policyPin,hash('sha256',$registry->snapshot())));
        backupCheck(base64_decode($registry->read(true)[$copyKey]['bytes'],true)===$copyBytes);
        backupCheck(Artisan::call('db:backup',$recovery+['--registry-sha256'=>$policyPin])===0);
        backupCheck(json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR)['registry_created']===false);
        // A distinct current register cannot be overwritten by a valid older bundle.
        backupCheck(unlink($recoveryRoot.'/bindings.json'));
        backupCheck($registry->publish($fixture+[hash('sha256','additional-private.png')=>[
            'kind'=>'news','context_id'=>456,'identity'=>hash('sha256','additional-context')]]));
        $newer=$registry->snapshot();
        backupCheck(Artisan::call('db:backup',$recovery+['--registry-sha256'=>$policyPin])===1);
        backupCheck(hash_equals($newer,$registry->snapshot()));
    } finally {config(['filesystems.disks.historical_media_policy.root'=>$policyRoot]);}
    backupCheck(hash_equals($policyPin,hash('sha256',$registry->snapshot())));
    echo "Actual backup includes private registry and protected message copy bytes, pinned isolated recovery, tamper and overwrite refusal PASS.\n";
    $path=$dir.'/'.$id.'/dump.sql.gz';
    backupCheck(hash_equals($m['sha256'],hash_file('sha256',$path))
        && (fileperms($path)&0777)===0600 && (fileperms($dir.'/'.$id.'/manifest.json')&0777)===0600);
    $stage='actual independent import';
    backupCheck(Artisan::call('db:backup',['--verify'=>$id,'--restore-check'=>true])===0);
    $receipt=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    backupCheck($receipt['isolated_restore_verified']===true);
    $c=$source->getConfig();$c['port']=3307;$c['database']='rmarchiv_backup_restore';
    config(['database.connections.backup_restore_ci'=>$c]);unset($c);
    $target=DB::connection('backup_restore_ci');
    backupCheck($target->table('backup_probe')->count()===1
        && hash_equals($bytes,$target->table('backup_probe')->where('id',1)->value('payload'))
        && hash_equals($bytes,$source->table('backup_probe')->where('id',1)->value('payload')));
    backupCheck($target->table('users')->where('id',1)->whereNull('backup_token_hash')
        ->whereNull('backup_token_created_at')->whereNull('backup_token_last_used_at')->exists()
        && $target->table('backup_restore_epoch')->where('id',1)->whereNull('cleared_at')->exists()
        && hash_equals($oldHash,$source->table('users')->where('id',1)->value('backup_token_hash'))
        && $source->table('backup_restore_epoch')->where('id',1)->whereNotNull('cleared_at')->exists());
    echo "Actual restored older Backup credential cleared, epoch quarantined, source untouched PASS.\n";
    backupCheck(Artisan::call('db:backup',['--verify'=>$id,'--restore-check'=>true])===1);
    // The command purges its named restore connection in finally even on
    // refusal. Recreate the independently checked fixture connection.
    $c=$source->getConfig();$c['port']=3307;$c['database']='rmarchiv_backup_restore';
    config(['database.connections.backup_restore_ci'=>$c]);unset($c);
    $target=DB::connection('backup_restore_ci');
    backupCheck($target->selectOne('SELECT DATABASE() AS db')->db==='rmarchiv_backup_restore'
        && $target->selectOne('SELECT @@hostname AS host')->host!==$source->selectOne('SELECT @@hostname AS host')->host
        && $service->inventory($target)['tables']===['backup_probe','backup_restore_epoch','users']
        && hash_equals($bytes,$target->table('backup_probe')->where('id',1)->value('payload')));
    echo "Actual compressed dump, private manifest, independent empty MariaDB import and exact binary row PASS.\n";
    $stage='tamper and retention';
    backupCheck(Artisan::call('db:backup',['--prune'=>true])===0);
    backupCheck(is_file($path));
    // The following deliberately aged copy is synthetic, never real evidence.
    $older=time()-31*86400;
    $oldId='backup-'.gmdate('Ymd\THis\Z',$older).'-'.bin2hex(random_bytes(8));
    $oldDir=$dir.'/'.$oldId;
    backupCheck(mkdir($oldDir,0700));
    backupCheck(copy($path,$oldDir.'/dump.sql.gz') && chmod($oldDir.'/dump.sql.gz',0600));
    backupCheck(copy($sidecar,$oldDir.'/'.HistoricalMediaBackup::FILE)
        && chmod($oldDir.'/'.HistoricalMediaBackup::FILE,0600));
    $oldManifest=json_decode(file_get_contents($dir.'/'.$id.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
    $oldManifest['id']=$oldId;
    $oldManifest['created_at']=gmdate('Y-m-d\TH:i:s\Z',$older);
    $oldManifest['completed_at']=$oldManifest['created_at'];
    backupCheck(file_put_contents($oldDir.'/manifest.json',json_encode($oldManifest,JSON_THROW_ON_ERROR))!==false
        && chmod($oldDir.'/manifest.json',0600));
    // Old genuine SQL-only format is still verifiable, but cannot recover policy.
    $legacy=$oldManifest;
    $legacy['version']=1;
    unset($legacy['historical_media_policy']);
    backupCheck(file_put_contents($oldDir.'/manifest.json',json_encode($legacy,JSON_THROW_ON_ERROR))!==false);
    backupCheck(Artisan::call('db:backup',['--verify'=>$oldId])===1);
    backupCheck(unlink($oldDir.'/'.HistoricalMediaBackup::FILE));
    backupCheck(Artisan::call('db:backup',['--verify'=>$oldId])===0);
    backupCheck(json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR)['historical_media_policy_verified']===false);
    backupCheck(Artisan::call('db:backup',['--verify'=>$oldId,'--restore-media-registry'=>true,
        '--registry-sha256'=>$policyPin])===1);
    backupCheck(copy($sidecar,$oldDir.'/'.HistoricalMediaBackup::FILE)
        && chmod($oldDir.'/'.HistoricalMediaBackup::FILE,0600));
    backupCheck(file_put_contents($oldDir.'/manifest.json',json_encode($oldManifest,JSON_THROW_ON_ERROR))!==false);
    backupCheck(Artisan::call('db:backup',['--prune'=>true])===0);
    $pruned=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    backupCheck($pruned['pruned']===1 && !file_exists($oldDir) && is_file($path));
    $original=file_get_contents($path);
    backupCheck(file_put_contents($path,$original.'tampered')===strlen($original)+8);
    clearstatcache(true,$path);
    backupCheck(Artisan::call('db:backup',['--verify'=>$id])===1);
    backupCheck(file_put_contents($path,$original)===strlen($original));
    clearstatcache(true,$path);
    backupCheck(Artisan::call('db:backup',['--verify'=>$id])===0);
    echo "Tampered dump rejected and fresh artifact retained PASS.\n";
    $stage='restore acknowledgement command';
    config(['backup.profile_enabled'=>false,'backup.restore_epoch'=>$oldEpoch]);
    $ack='security:backup-reset-after-restore';
    $options=['--writers-fenced'=>true,'--grants-reviewed'=>true];
    backupCheck(Artisan::call($ack,$options)===1);
    $newEpoch=bin2hex(random_bytes(32));
    config(['backup.restore_epoch'=>$newEpoch]);
    backupCheck(Artisan::call($ack)===1);
    config(['backup.profile_enabled'=>true]);
    backupCheck(Artisan::call($ack,$options)===1);
    config(['backup.profile_enabled'=>false]);
    backupCheck(Artisan::call($ack,$options)===0);
    $receipt=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    backupCheck($receipt===['credentials_invalidated'=>1,'epoch_acknowledged'=>true,
        'profile_enabled'=>false,'promotion_authorized'=>false]);
    backupCheck($source->table('users')->where('id',1)->whereNull('backup_token_hash')
        ->whereNull('backup_token_created_at')->whereNull('backup_token_last_used_at')->exists()
        && $source->table('backup_restore_epoch')->where('id',1)->where('epoch',$newEpoch)->whereNotNull('cleared_at')->exists()
        && Artisan::call($ack,$options)===1);
    echo "Mandatory fresh external epoch and all-credential invalidation command PASS.\n";
    $stage='cleanup';
    foreach (['backup_probe','backup_restore_epoch','users'] as $table) {
        $source->statement('DROP TABLE '.$table);
        $target->statement('DROP TABLE '.$table);
    }
    $created=false;
    backupCheck($service->inventory($source)===['tables'=>[],'engines'=>[],'objects'=>0]
        && $service->inventory($target)===['tables'=>[],'engines'=>[],'objects'=>0]);
    echo "Isolated database backup source and restore cleanup PASS.\n";
} catch (Throwable) {
    // No Artisan diagnostics, query data or secret-bearing exception.
    fwrite(STDERR,"Isolated database backup failed at ".$stage.".\n");
    $exit=1;
} finally {
    if ($created && $source!==null) {
        try {$source->statement('DROP TABLE IF EXISTS player_file_gamefile_rel');$source->statement('DROP TABLE IF EXISTS player_file_hashes');$source->statement('DROP TABLE IF EXISTS backup_nontransactional');$source->statement('DROP TABLE IF EXISTS backup_probe');$source->statement('DROP TABLE IF EXISTS backup_restore_epoch');$source->statement('DROP TABLE IF EXISTS users');} catch (Throwable) {}
    }
    if ($dir!==null) {
        // Only this invocation's private test directory, not any real backup.
        foreach ([$id,$oldId,$exceptionId] as $bundle) {
            if (is_string($bundle) && preg_match('/\Abackup-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\z/',$bundle)) {
                @unlink($dir.'/'.$bundle.'/dump.sql.gz');@unlink($dir.'/'.$bundle.'/manifest.json');
                @unlink($dir.'/'.$bundle.'/'.HistoricalMediaBackup::FILE);@rmdir($dir.'/'.$bundle);
            }
        }
        @unlink($dir.'/.backup.lock');@rmdir($dir);
    }
    foreach ([$policyRoot,$recoveryRoot] as $private) {
        if (is_string($private) && is_dir($private)) {
            @unlink($private.'/bindings.json');@rmdir($private);
        }
    }
}
exit($exit);
