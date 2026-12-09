<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;

/** Private logical snapshot. No shell, no secret argv, no raw subprocess diagnostics. */
final class DatabaseBackup
{
    private const NAME='/\A[a-zA-Z0-9_]{1,64}\z/';
    private const ID='/\Abackup-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}\z/';
    private const PRECONVERSION='single-transaction-innodb-myisam-assumed-static';
    private const PRECONVERSION_TABLES=['player_file_gamefile_rel','player_file_hashes'];
    private const PRECONVERSION_UPDATES=['2024-01-30 21:05:18','2024-01-30 21:05:19'];
    private const PRECONVERSION_WARNING='MyISAM is not transactionally consistent. Owner-approved static-data assumption only, no global read lock. Unchanged metadata and row counts do not prove absence of concurrent writes.';

    private static function require(bool $ok): void
    {
        if (!$ok) throw new RuntimeException('Database backup validation failed.');
    }

    /** MariaDB quoted option-file grammar. Reject ambiguous control characters. */
    public static function optionValue(#[\SensitiveParameter] string $value): string
    {
        self::require(!preg_match('/[\x00-\x1f\x7f]/',$value));
        return '"'.str_replace(['\\','"'],['\\\\','\\"'],$value).'"';
    }

    /** A canonical owner-only directory outside the entire checkout, not just public/. */
    public static function privateDirectory(string $path): string
    {
        self::require(function_exists('posix_geteuid') && str_starts_with($path,'/')
            && realpath($path)===$path && !is_link($path));
        $s=@lstat($path);
        self::require(is_array($s) && ($s['mode']&0170000)===0040000
            && ($s['mode']&0777)===0700 && $s['uid']===posix_geteuid());
        return $path;
    }

    private function root(): string
    {
        $root=self::privateDirectory((string)config('database_backup.directory'));
        $repo=realpath(base_path());
        self::require(is_string($repo) && $root!==$repo && !str_starts_with($root,$repo.'/'));
        return $root;
    }

    private static function privateFile(string $path): array
    {
        clearstatcache(true,$path);
        $s=@lstat($path);
        self::require(is_array($s) && !is_link($path) && realpath($path)===$path
            && ($s['mode']&0170000)===0100000 && ($s['mode']&0777)===0600
            && $s['uid']===posix_geteuid() && $s['nlink']===1);
        return $s;
    }

    /** Run only while a private tmpfs options file exists. No persistent credential scratch. */
    public static function withOptions(#[\SensitiveParameter] array $config,callable $action): mixed
    {
        self::require(realpath('/dev/shm')==='/dev/shm' && function_exists('posix_geteuid'));
        $tmpfs=false;
        foreach (@file('/proc/self/mountinfo',FILE_IGNORE_NEW_LINES)?:[] as $line) {
            $fields=explode(' ',$line);
            if (($fields[4]??null)==='/dev/shm' && str_contains($line,' - tmpfs ')) $tmpfs=true;
        }
        self::require($tmpfs);
        self::require(($config['driver']??null)==='mysql'
            && empty($config['unix_socket']) && empty($config['read']) && empty($config['write'])
            && empty($config['url']) && empty($config['options']));
        $host=$config['host']??null;
        $port=filter_var($config['port']??3306,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>65535]]);
        self::require(is_string($host) && preg_match('/\A[a-zA-Z0-9._-]{1,253}\z/',$host)===1
            && $port!==false && is_string($config['username']??null) && is_string($config['password']??null));
        $data="[client]\nprotocol=tcp\nhost=".self::optionValue($host)."\nport=".$port
            ."\nuser=".self::optionValue($config['username'])."\npassword=".self::optionValue($config['password'])."\n";
        $dir='/dev/shm/rmarchiv-db-backup-'.bin2hex(random_bytes(16));
        $path=$dir.'/client.cnf';
        $old=umask(0077);
        $created=false;
        try {
            self::require($created=@mkdir($dir,0700));
            $fp=@fopen($path,'xb');
            self::require(is_resource($fp));
            try {
                self::require(@fwrite($fp,$data)===strlen($data) && @fflush($fp));
            } finally {fclose($fp);}
            unset($data,$config);
            self::privateFile($path);
            // Best-effort cleanup also on normal PHP fatal shutdown; SIGKILL
            // cannot be trapped. The scratch lives only on owner-private tmpfs.
            register_shutdown_function(static function () use ($path,$dir) {@unlink($path);@rmdir($dir);});
            return $action($path);
        } finally {
            $ok=!$created || ((!file_exists($path)||@unlink($path)) && (!is_dir($dir)||@rmdir($dir)));
            umask($old);
            self::require($ok);
        }
    }

    /** Only actual executable in a trusted distribution location. */
    public static function binary(string $name): string
    {
        self::require(in_array($name,['mariadb-dump','mariadb','gzip'],true));
        $path='/usr/bin/'.$name;
        self::require(is_file($path) && is_executable($path));
        return $path;
    }

    /** Do not inherit DB_PASSWORD, MYSQL_PWD, HOME, or arbitrary parent env. */
    public static function childEnvironment(): array
    {
        // proc_open receives this exact environment (Symfony Process merges by default).
        return ['PATH'=>'/usr/bin:/bin','LANG'=>'C','LC_ALL'=>'C','HOME'=>'/nonexistent'];
    }

    public function inventory(Connection $db): array
    {
        $name=$db->getDatabaseName();
        self::require(is_string($name) && preg_match(self::NAME,$name)===1 && $db->transactionLevel()===0);
        $tables=[];
        $engines=[];
        foreach ($db->select('SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_TYPE=? ORDER BY TABLE_NAME',[$name,'BASE TABLE']) as $row) {
            self::require(is_string($row->name) && preg_match(self::NAME,$row->name)===1
                && is_string($row->engine) && preg_match(self::NAME,$row->engine)===1);
            $tables[]=$row->name;
            $engines[$row->engine]=($engines[$row->engine]??0)+1;
        }
        sort($tables,SORT_STRING);
        ksort($engines,SORT_STRING);
        $objects=0;
        foreach (['VIEWS'=>'TABLE_SCHEMA','ROUTINES'=>'ROUTINE_SCHEMA','TRIGGERS'=>'TRIGGER_SCHEMA','EVENTS'=>'EVENT_SCHEMA'] as $table=>$column) {
            $objects+=(int)$db->selectOne("SELECT COUNT(*) AS n FROM information_schema.$table WHERE $column=?",[$name])->n;
        }
        return ['tables'=>$tables,'engines'=>$engines,'objects'=>$objects];
    }

    /** Refuse mixed engines or unsupported objects rather than silently omit anything. */
    public static function consistent(array $inventory): bool
    {
        return $inventory['tables']!==[] && array_keys($inventory['engines'])===['InnoDB']
            && $inventory['objects']===0 && $inventory['engines']['InnoDB']===count($inventory['tables']);
    }

    /** Narrow, explicitly selected DEV pre-conversion exception, never a fallback. */
    private function preconversionState(Connection $db,array $inventory): array
    {
        $ci=app()->environment('testing') && getenv('GITHUB_ACTIONS')==='true'
            && getenv('RMARCHIV_TEST_ISOLATED')==='1'
            && $db->getDatabaseName()==='rmarchiv_test' && $db->getConfig('host')==='127.0.0.1'
            && (int)$db->getConfig('port')===3306 && $db->getConfig('username')==='rmarchiv_test';
        $dev=!app()->environment('production','testing') && config('app.url')==='https://dev.rmarchiv.de'
            && config('app.debug')===false
            && trim((string)@file_get_contents(base_path('.git/HEAD')))==='ref: refs/heads/dev';
        self::require(($ci||$dev) && $inventory['objects']===0
            && $inventory['engines']===['InnoDB'=>count($inventory['tables'])-2,'MyISAM'=>2]
            && count($inventory['tables'])>2 && ($ci||count($inventory['tables'])===92));
        $state=[];
        foreach ($db->select("SELECT TABLE_NAME AS name, ENGINE AS engine, UPDATE_TIME AS updated_at FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_TYPE='BASE TABLE' AND ENGINE<>'InnoDB' ORDER BY TABLE_NAME",[$db->getDatabaseName()]) as $row) {
            self::require($row->engine==='MyISAM' && in_array($row->name,self::PRECONVERSION_TABLES,true)
                && is_string($row->updated_at) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/',$row->updated_at)===1);
            $state[]=['table'=>$row->name,'last_update'=>$row->updated_at,
                'rows'=>(int)$db->table($row->name)->count()];
        }
        self::require(array_column($state,'table')===self::PRECONVERSION_TABLES
            && ($ci||array_column($state,'last_update')===self::PRECONVERSION_UPDATES));
        return $state;
    }

    /** Verification is integrity/coverage, never a consistency upgrade. */
    private static function validatePreconversionManifest(array $m): void
    {
        $state=$m['nontransactional_tables']??null;
        self::require(is_array($state) && array_is_list($state) && count($state)===2
            && array_column($state,'table')===self::PRECONVERSION_TABLES
            && ($m['myisam_consistency_guaranteed']??null)===false
            && ($m['global_read_lock']??null)===false
            && ($m['consistency_warning']??null)===self::PRECONVERSION_WARNING
            && ($m['owner_decision']??null)==='2026-12-09T01:14:00+01:00');
        foreach ($state as $row) {
            self::require(is_string($row['last_update']??null)
                && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/',$row['last_update'])===1
                && is_int($row['rows']??null) && $row['rows']>=0
                && in_array($row['table'],$m['table_names'],true));
        }
    }

    public function schemaPin(Connection $db,array $tables): string
    {
        $ctx=hash_init('sha256');
        foreach ($tables as $table) {
            self::require(preg_match(self::NAME,$table)===1);
            $row=(array)$db->selectOne('SHOW CREATE TABLE '.$db->getQueryGrammar()->wrapTable($table));
            $sql=$row['Create Table']??null;
            self::require(is_string($sql));
            // Concurrent INSERT may legitimately change AUTO_INCREMENT only.
            $sql=preg_replace('/ AUTO_INCREMENT=[0-9]+(?= |$)/','',$sql);
            hash_update($ctx,$table."\0".$sql."\0");
        }
        return hash_final($ctx);
    }

    /** Stream compressed stdout, discard stderr content and fail on any diagnostic. */
    private function dump(string $optionFile,string $database,string $output,int $timeout): void
    {
        $args=[self::binary('mariadb-dump'),'--defaults-file='.$optionFile,'--single-transaction',
            '--skip-lock-tables','--skip-lock-all-tables','--quick','--hex-blob','--no-tablespaces','--skip-add-locks',
            '--routines','--events','--triggers','--default-character-set=utf8mb4',$database];
        $proc=@proc_open($args,[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,self::childEnvironment());
        self::require(is_resource($proc));
        $gz=null;
        $code=-1;
        try {
            $gz=@gzopen($output,'wb6');
            self::require(is_resource($gz));
            foreach ($pipes as $pipe) stream_set_blocking($pipe,false);
            $deadline=microtime(true)+$timeout;
            $diagnostic=false;
            do {
                self::require(microtime(true)<$deadline);
                $read=array_values(array_filter($pipes,fn($p)=>!feof($p)));
                if ($read) {
                    $write=null;$except=null;
                    self::require(@stream_select($read,$write,$except,1)!==false);
                    foreach ($read as $pipe) {
                        $chunk=@fread($pipe,65536);
                        self::require(is_string($chunk));
                        if ($pipe===$pipes[2]) $diagnostic=$diagnostic||$chunk!=='';
                        elseif ($chunk!=='') self::require(@gzwrite($gz,$chunk)===strlen($chunk));
                    }
                }
                $status=proc_get_status($proc);
                if (!$status['running'] && $status['exitcode']!==-1) $code=$status['exitcode'];
            } while ($status['running'] || !feof($pipes[1]) || !feof($pipes[2]));
            self::require(!$diagnostic);
            $closed=@gzclose($gz);
            $gz=null;
            self::require($closed);
        } finally {
            if (is_resource($gz)) @gzclose($gz);
            foreach ($pipes as $pipe) fclose($pipe);
            if (proc_get_status($proc)['running']) @proc_terminate($proc,9);
            $exit=proc_close($proc);
            if ($code===-1) $code=$exit;
        }
        self::require($code===0);
    }

    /** Validate compressed CRC, full EOF, exact CREATE TABLE set and dump footer. */
    public static function inspectDump(string $path,array $expected): void
    {
        self::privateFile($path);
        $proc=@proc_open([self::binary('gzip'),'-t','--',$path],
            [0=>['file','/dev/null','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],$pipes,null,self::childEnvironment());
        self::require(is_resource($proc) && proc_close($proc)===0);
        $gz=@gzopen($path,'rb');
        self::require(is_resource($gz));
        $tables=[];$last='';$start=true;
        try {
            while (!gzeof($gz)) {
                $part=@gzgets($gz,65536);
                if ($part===false) {self::require(gzeof($gz));break;}
                if ($start && preg_match('/\ACREATE TABLE \x60([a-zA-Z0-9_]{1,64})\x60 \(/',$part,$m)) $tables[]=$m[1];
                $end=str_ends_with($part,"\n");
                if ($start && $end && trim($part)!=='') $last=rtrim($part,"\r\n");
                elseif (!$end || !$start) $last='';
                $start=$end;
            }
        } finally {gzclose($gz);}
        sort($tables,SORT_STRING);
        self::require($tables===$expected && preg_match('/\A-- Dump completed on [0-9 -:]+\z/',$last)===1);
    }

    private function locked(callable $fn): mixed
    {
        $root=$this->root();
        $old=umask(0077);
        $lock=$root.'/.backup.lock';
        $fp=null;
        try {
            self::require(!is_link($lock));
            $fp=@fopen($lock,'c+b');
            self::require(is_resource($fp));
            self::privateFile($lock);
            self::require(flock($fp,LOCK_EX|LOCK_NB));
            return $fn($root);
        } finally {
            if (is_resource($fp)) fclose($fp);
            umask($old);
        }
    }

    public function create(Connection $db,array $inventory,bool $preconversion=false): array
    {
        self::require($preconversion||self::consistent($inventory));
        return $this->locked(function ($root) use ($db,$inventory,$preconversion) {
            $state=null;
            if ($preconversion) {
                // First backup only, in the dedicated directory. Never overwrite
                // or reuse an already published or incomplete prior bundle.
                foreach (new \FilesystemIterator($root,\FilesystemIterator::SKIP_DOTS) as $entry) {
                    self::require($entry->getFilename()==='.backup.lock');
                }
                $state=$this->preconversionState($db,$inventory);
            }
            $started=time();
            $id='backup-'.gmdate('Ymd\THis\Z',$started).'-'.bin2hex(random_bytes(8));
            $dir=$root.'/.pending-'.$id;
            $out=$dir.'/dump.sql.gz';
            $manifest=$dir.'/manifest.json';
            self::require(@mkdir($dir,0700));
            try {
                $media=app(HistoricalMediaBackup::class)->capture($dir);
                $pin=$this->schemaPin($db,$inventory['tables']);
                self::withOptions($db->getConfig(),fn($path)=>$this->dump($path,$db->getDatabaseName(),$out,
                    (int)config('database_backup.timeout_seconds',600)));
                self::require($inventory===$this->inventory($db)
                    && hash_equals($pin,$this->schemaPin($db,$inventory['tables'])));
                if ($preconversion) self::require($state===$this->preconversionState($db,$inventory));
                self::inspectDump($out,$inventory['tables']);
                $size=self::privateFile($out)['size'];
                $sha=hash_file('sha256',$out);
                self::require(is_string($sha) && $size>0);
                // Fail rather than publish a database backup with a stale policy snapshot.
                self::require(hash_equals($media['sha256'],hash('sha256',app(HistoricalMediaBindings::class)->snapshot())));
                $receipt=['version'=>2,'id'=>$id,'created_at'=>gmdate('Y-m-d\TH:i:s\Z',$started),
                    'completed_at'=>gmdate('Y-m-d\TH:i:s\Z'),
                    'database'=>$db->getDatabaseName(),'tables'=>count($inventory['tables']),
                    'table_names'=>$inventory['tables'],'bytes'=>$size,'sha256'=>$sha,
                    'consistency'=>$preconversion?self::PRECONVERSION:'single-transaction-innodb','schema_sha256'=>$pin,
                    'historical_media_policy'=>$media];
                if ($preconversion) {
                    $receipt+=['owner_decision'=>'2026-12-09T01:14:00+01:00',
                        'global_read_lock'=>false,'myisam_consistency_guaranteed'=>false,
                        'consistency_warning'=>self::PRECONVERSION_WARNING,'nontransactional_tables'=>$state];
                    self::validatePreconversionManifest($receipt);
                }
                $fp=@fopen($manifest,'xb');
                self::require(is_resource($fp));
                try {
                    $json=json_encode($receipt,JSON_THROW_ON_ERROR)."\n";
                    self::require(@fwrite($fp,$json)===strlen($json)&&@fflush($fp));
                } finally {fclose($fp);}
                self::privateFile($manifest);
                foreach ([$out,$manifest] as $file) {
                    $sync=@fopen($file,'r+b');
                    self::require(is_resource($sync));
                    try {self::require(@fsync($sync));} finally {fclose($sync);}
                }
                self::require(!file_exists($root.'/'.$id) && @rename($dir,$root.'/'.$id));
                return $receipt;
            } finally {
                // Only remove this invocation's uncommitted artifacts.
                if (is_dir($dir)) {@unlink($manifest);@unlink($out);@unlink($dir.'/'.HistoricalMediaBackup::FILE);@rmdir($dir);}
            }
        });
    }

    private function verifyAt(string $root,string $id): array
    {
        self::require(preg_match(self::ID,$id)===1);
        $dir=self::privateDirectory($root.'/'.$id);
        $manifest=$dir.'/manifest.json';
        self::require(self::privateFile($manifest)['size']<=65536);
        $m=json_decode((string)file_get_contents($manifest),true,512,JSON_THROW_ON_ERROR);
        self::require(is_array($m) && in_array($m['version']??null,[1,2],true) && ($m['id']??null)===$id
            && in_array($m['consistency']??null,['single-transaction-innodb',self::PRECONVERSION],true)
            && is_string($m['database']??null) && preg_match(self::NAME,$m['database'])===1
            && is_string($m['created_at']??null) && preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/',$m['created_at'])===1
            && is_array($m['table_names']??null) && array_is_list($m['table_names'])
            && ($m['tables']??null)===count($m['table_names']) && $m['tables']>0
            && is_int($m['bytes']??null) && $m['bytes']>0
            && is_string($m['sha256']??null) && preg_match('/\A[a-f0-9]{64}\z/',$m['sha256'])===1);
        $timestamp=strtotime($m['created_at']);
        self::require($timestamp!==false && gmdate('Y-m-d\TH:i:s\Z',$timestamp)===$m['created_at']
            && str_starts_with($id,'backup-'.gmdate('Ymd\THis\Z',$timestamp).'-')
            && is_string($m['schema_sha256']??null) && preg_match('/\A[a-f0-9]{64}\z/',$m['schema_sha256'])===1);
        foreach ($m['table_names'] as $t) self::require(is_string($t)&&preg_match(self::NAME,$t)===1);
        $sorted=array_values(array_unique($m['table_names']));
        sort($sorted,SORT_STRING);
        self::require($sorted===$m['table_names']);
        if ($m['consistency']===self::PRECONVERSION) self::validatePreconversionManifest($m);
        else self::require(!array_key_exists('nontransactional_tables',$m) && !array_key_exists('consistency_warning',$m));
        $out=$dir.'/dump.sql.gz';
        self::require(self::privateFile($out)['size']===$m['bytes'] && hash_equals($m['sha256'],(string)hash_file('sha256',$out)));
        self::inspectDump($out,$m['table_names']);
        $expected=['.','..','dump.sql.gz','manifest.json'];
        if ($m['version']===2) {
            self::require(is_array($m['historical_media_policy']??null));
            app(HistoricalMediaBackup::class)->verify($dir,$m['historical_media_policy']);
            $expected[]=HistoricalMediaBackup::FILE;
        } else {
            // Legacy SQL-only bundles are verifiable, never policy recovery sources.
            self::require(!array_key_exists('historical_media_policy',$m));
        }
        sort($expected,SORT_STRING);
        self::require(scandir($dir)===$expected);
        return $m;
    }

    public function verify(string $id): array
    {
        return $this->locked(fn($root)=>$this->verifyAt($root,$id));
    }

    /** Explicit recovery from a verified bundle and independently retained current policy pin. */
    public function restoreMediaRegistry(string $id,string $database,string $expectedCurrentSha): bool
    {
        return $this->locked(function ($root) use ($id,$database,$expectedCurrentSha) {
            $m=$this->verifyAt($root,$id);
            self::require($m['version']===2 && $m['database']===$database
                && $m['consistency']==='single-transaction-innodb');
            return app(HistoricalMediaBackup::class)->recover($root.'/'.$id,$m['historical_media_policy'],$expectedCurrentSha);
        });
    }

    /** Actual import only into the dedicated empty disposable CI service. */
    public function restoreCheck(string $id,Connection $source,Connection $target): void
    {
        self::require(app()->environment('testing') && getenv('GITHUB_ACTIONS')==='true'
            && getenv('RMARCHIV_TEST_ISOLATED')==='1'
            && $source->getDatabaseName()==='rmarchiv_test'
            && $target->getDatabaseName()==='rmarchiv_backup_restore'
            && $target->getConfig('host')==='127.0.0.1' && (int)$target->getConfig('port')===3307
            && $target->getConfig('username')==='rmarchiv_test'
            && $target->transactionLevel()===0);
        $sourceHost=$source->selectOne('SELECT @@hostname AS host')->host;
        self::require($target->selectOne('SELECT @@hostname AS host')->host!==$sourceHost
            && $this->inventory($target)===['tables'=>[],'engines'=>[],'objects'=>0]);
        $this->locked(function ($root) use ($id,$source,$target) {
            $m=$this->verifyAt($root,$id);
            self::require($m['version']===2 && $m['database']===$source->getDatabaseName()
                && $m['consistency']==='single-transaction-innodb');
            app(HistoricalMediaBackup::class)->rehearse($root.'/'.$id,$m['historical_media_policy']);
            self::withOptions($target->getConfig(),function ($optionFile) use ($root,$id,$target) {
                $proc=@proc_open([self::binary('mariadb'),'--defaults-file='.$optionFile,
                    '--binary-mode','--default-character-set=utf8mb4',$target->getDatabaseName()],
                    [0=>['pipe','r'],1=>['file','/dev/null','w'],2=>['file','/dev/null','w']],
                    $pipes,null,self::childEnvironment());
                self::require(is_resource($proc));
                $gz=null;
                try {
                    $gz=@gzopen($root.'/'.$id.'/dump.sql.gz','rb');
                    self::require(is_resource($gz));
                    stream_set_blocking($pipes[0],false);
                    $deadline=microtime(true)+120;
                    while (!gzeof($gz)) {
                        $chunk=@gzread($gz,65536);
                        self::require(is_string($chunk));
                        while ($chunk!=='') {
                            self::require(microtime(true)<$deadline);
                            $write=[$pipes[0]];$read=null;$except=null;
                            $ready=@stream_select($read,$write,$except,1);
                            self::require($ready!==false);
                            if (!$ready) continue;
                            $n=@fwrite($pipes[0],$chunk);
                            self::require(is_int($n)&&$n>0);
                            $chunk=substr($chunk,$n);
                        }
                    }
                    fclose($pipes[0]);unset($pipes[0]);
                    do {
                        self::require(microtime(true)<$deadline);
                        $status=proc_get_status($proc);
                        if ($status['running']) usleep(100000);
                    } while ($status['running']);
                    $code=$status['exitcode'];
                    $exit=proc_close($proc);$proc=null;
                    self::require(($code===-1?$exit:$code)===0);
                } finally {
                    if (is_resource($gz)) gzclose($gz);
                    if (isset($pipes[0])&&is_resource($pipes[0])) fclose($pipes[0]);
                    if (is_resource($proc)) {@proc_terminate($proc,9);proc_close($proc);}
                }
            });
            $restored=$this->inventory($target);
            self::require(self::consistent($restored) && $restored['tables']===$m['table_names']);
            // The schema pin excludes mutable AUTO_INCREMENT counters.
            self::require(hash_equals($m['schema_sha256'],$this->schemaPin($target,$restored['tables'])));
            // Exact import checks precede mandatory quarantine. No promotion.
            app(BackupRestoreEpoch::class)->quarantine($target);
        });
    }

    /** Explicit operator action only, never automatic on create. */
    public function prune(string $database): int
    {
        $days=filter_var(config('database_backup.retention_days'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>3650]]);
        self::require($days!==false);
        return $this->locked(function ($root) use ($database,$days) {
            $eligible=[];
            foreach (new \FilesystemIterator($root,\FilesystemIterator::SKIP_DOTS) as $entry) {
                $id=$entry->getFilename();
                if (!preg_match(self::ID,$id)) continue;
                $m=$this->verifyAt($root,$id);
                if ($m['database']===$database && strtotime($m['created_at'])<time()-86400*$days) $eligible[$id]=$m['version'];
            }
            foreach ($eligible as $id=>$version) {
                $dir=$root.'/'.$id;
                self::require(count(scandir($dir))===($version===2?5:4));
                if ($version===2) self::require(@unlink($dir.'/'.HistoricalMediaBackup::FILE));
                self::require(@unlink($dir.'/dump.sql.gz') && @unlink($dir.'/manifest.json') && @rmdir($dir));
            }
            return count($eligible);
        });
    }
}
