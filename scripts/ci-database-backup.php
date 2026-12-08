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
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

$stage='context';
$dir=null;$target=null;$id=null;$oldId=null;$source=null;$created=false;$exit=0;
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
    $dir=getenv('RUNNER_TEMP').'/rm-db-backup-'.bin2hex(random_bytes(8));
    backupCheck(mkdir($dir,0700));
    config(['database_backup.directory'=>$dir,'database_backup.retention_days'=>30]);
    $stage='synthetic mixed-engine refusal';
    $source->statement('CREATE TABLE backup_probe (id INT PRIMARY KEY, payload VARBINARY(1024) NOT NULL) ENGINE=InnoDB');
    $created=true;
    $source->statement('CREATE TABLE backup_nontransactional (id INT PRIMARY KEY) ENGINE=MyISAM');
    $bytes=random_bytes(1024);
    $source->table('backup_probe')->insert(['id'=>1,'payload'=>$bytes]);
    backupCheck(Artisan::call('db:backup')===1);
    $refusal=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    backupCheck($refusal['backup_created']===false && $refusal['engines']===['InnoDB'=>1,'MyISAM'=>1]
        && count(scandir($dir))===2);
    $source->statement('DROP TABLE backup_nontransactional');
    echo "Mixed-engine backup refused without artifact PASS.\n";
    $stage='actual dump and manifest';
    backupCheck(Artisan::call('db:backup')===0);
    $m=json_decode(trim(Artisan::output()),true,512,JSON_THROW_ON_ERROR);
    $id=$m['id'];
    backupCheck($m['database']==='rmarchiv_test' && $m['tables']===1 && $m['verified']===true
        && $m['isolated_restore_verified']===false && $m['bytes']>0);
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
    backupCheck(Artisan::call('db:backup',['--verify'=>$id,'--restore-check'=>true])===1);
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
    $oldManifest=json_decode(file_get_contents($dir.'/'.$id.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);
    $oldManifest['id']=$oldId;
    $oldManifest['created_at']=gmdate('Y-m-d\TH:i:s\Z',$older);
    $oldManifest['completed_at']=$oldManifest['created_at'];
    backupCheck(file_put_contents($oldDir.'/manifest.json',json_encode($oldManifest,JSON_THROW_ON_ERROR))!==false
        && chmod($oldDir.'/manifest.json',0600));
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
    $stage='cleanup';
    $source->statement('DROP TABLE backup_probe');
    $created=false;
    $target->statement('DROP TABLE backup_probe');
    backupCheck($service->inventory($source)===['tables'=>[],'engines'=>[],'objects'=>0]
        && $service->inventory($target)===['tables'=>[],'engines'=>[],'objects'=>0]);
    echo "Isolated database backup source and restore cleanup PASS.\n";
} catch (Throwable) {
    // No Artisan diagnostics, query data or secret-bearing exception.
    fwrite(STDERR,"Isolated database backup failed at ".$stage.".\n");
    $exit=1;
} finally {
    if ($created && $source!==null) {
        try {$source->statement('DROP TABLE IF EXISTS backup_nontransactional');$source->statement('DROP TABLE IF EXISTS backup_probe');} catch (Throwable) {}
    }
    if ($dir!==null) {
        // Only this invocation's private test directory, not any real backup.
        foreach ([$id,$oldId] as $bundle) {
            if (is_string($bundle) && preg_match('/\Abackup-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\z/',$bundle)) {
                @unlink($dir.'/'.$bundle.'/dump.sql.gz');@unlink($dir.'/'.$bundle.'/manifest.json');@rmdir($dir.'/'.$bundle);
            }
        }
        @unlink($dir.'/.backup.lock');@rmdir($dir);
    }
}
exit($exit);
