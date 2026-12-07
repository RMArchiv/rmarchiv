<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\IsolatedErasureJournal;
use App\Services\PlaytimeRestoreBarrier;
use App\Support\DevRestoreRehearsalTarget;
use App\Support\InternalQaCommandEnvironment;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * Offline rehearsal only. No live erasure, backup promotion or web integration.
 * The current head pin must be retained independently by the operator.
 */
final class RehearsePlaytimeRestore extends Command
{
    protected $signature='privacy:restore-checkpoint
        {phase : baseline, intent, complete or reapply}
        {scope : Unique restore rehearsal scope}
        {journal-dir : Private journal directory}
        {head-dir : Separately mounted private key and independent head directory}
        {--expected-head= : Independently retained current encrypted journal head digest}
        {--restored-checkpoint= : Independently retained digest of the pre-erasure checkpoint}
        {--expected-database= : Separately named disposable DEV clone}
        {--expected-server= : Independently identified clone fingerprint}
        {--source-server= : Independently identified original DEV fingerprint}
        {--expected-revision= : Exact tested dev revision}
        {--ci : Disposable CI only}';
    protected $description='Seal erasure tombstone checkpoints and reapply them only in a quarantined restore rehearsal';

    public function handle(): int
    {
        try {
            if ($this->option('env')!==null || InternalQaCommandEnvironment::refusal()!==null) {
                throw new RuntimeException('Unsupported restore environment.');
            }
            $phase=(string)$this->argument('phase');
            $scope=(string)$this->argument('scope');
            if (!in_array($phase,['baseline','intent','complete','reapply'],true)
                || !preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/',$scope)) {
                throw new RuntimeException('Unsupported restore phase or scope.');
            }
            $target=null;
            if ($this->option('ci')) {
                if (!app()->environment('testing') || getenv('GITHUB_ACTIONS')!=='true'
                    || getenv('RMARCHIV_TEST_ISOLATED')!=='1' || getenv('RMARCHIV_RESTORE_CI')!=='1'
                    || config('app.url')!=='http://localhost' || config('database.default')!=='mysql'
                    || config('session.driver')!=='array' || config('cache.default')!=='array'
                    || config('mail.default')!=='array' || config('oidc.enabled')
                    || config('playtime.community_public_enabled')!==false
                    || config('playtime.community_aggregation_enabled')!==false) {
                    throw new RuntimeException('Disposable CI restore context required.');
                }
                foreach (['expected-database','expected-server','source-server','expected-revision'] as $name) {
                    if ($this->option($name)!==null) throw new RuntimeException('Unexpected DEV target in CI.');
                }
                $root=realpath((string)getenv('RUNNER_TEMP'));
                if (!$root || $this->argument('journal-dir')!==$root.'/rm-native-erasure-journal'
                    || $this->argument('head-dir')!==$root.'/rm-native-erasure-head'
                    || $scope!=='rmarchiv-ci-native-restore') {
                    throw new RuntimeException('Unexpected CI evidence directory or scope.');
                }
                $barrier=app(PlaytimeRestoreBarrier::class);
            } else {
                $target=DevRestoreRehearsalTarget::open((string)$this->option('expected-database'),
                    (string)$this->option('expected-server'),(string)$this->option('source-server'),
                    (string)$this->option('expected-revision'));
                if (!preg_match('/\Armarchiv-dev-restore-[a-f0-9]{12}\z/',$scope)
                    || (string)$this->option('expected-database')!=='rmarchiv_restore_'.substr($scope,-12)) {
                    throw new RuntimeException('DEV evidence scope must match the disposable clone name.');
                }
                $barrier=PlaytimeRestoreBarrier::forDevRehearsal($target);
            }
            $journalDir=DevRestoreRehearsalTarget::privateDirectory((string)$this->argument('journal-dir'));
            $headDir=DevRestoreRehearsalTarget::privateDirectory((string)$this->argument('head-dir'));
            if ($journalDir===$headDir || str_starts_with($journalDir,$headDir.'/')
                || str_starts_with($headDir,$journalDir.'/')) {
                throw new RuntimeException('Journal and independent head require separate directories.');
            }
            $path=$journalDir.'/current.journal';
            $keyPath=$headDir.'/key';
            $headPath=$headDir.'/head.json';
            $pin=$this->option('expected-head');
            $restored=$this->option('restored-checkpoint');
            if ($phase==='baseline' ? $pin!==null : !is_string($pin)||!preg_match('/\A[a-f0-9]{64}\z/',$pin)) {
                throw new RuntimeException('Exact independent head pin required after baseline.');
            }
            if ($phase==='reapply' ? !is_string($restored)||!preg_match('/\A[a-f0-9]{64}\z/',$restored) : $restored!==null) {
                throw new RuntimeException('Exact pre-erasure checkpoint pin required for reapply.');
            }

            // Reapply does not write or lock a mutable head. Mount both evidence
            // directories read-only and fence all evidence writers externally.
            $lock=null;
            if ($phase!=='reapply') {
                $lock=$this->writerLock($headDir.'/writer.lock');
            }
            try {
                if ($phase==='baseline') {
                    foreach ([$path,$keyPath,$headPath] as $file) {
                        if (file_exists($file)||is_link($file)) throw new RuntimeException('Baseline evidence already exists.');
                    }
                    $checkpoint=$barrier->capture($scope);
                    $key=random_bytes(SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
                    $this->writeExclusive($keyPath,$key);
                    $journal=new IsolatedErasureJournal($path,$key,$scope,$target);
                    $head=$journal->append($checkpoint,null);
                    $this->publish($headPath,$head);
                    $result=['head'=>$head,'checkpoint_sha256'=>hash('sha256',$checkpoint)];
                } else {
                    $head=$this->head($headPath,$pin);
                    $key=$this->readPrivate($keyPath,SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
                    if (strlen($key)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES) throw new RuntimeException('Invalid journal key.');
                    $journal=new IsolatedErasureJournal($path,$key,$scope,$target);
                    if ($phase==='intent') {
                        $checkpoint=$barrier->capture($scope);
                        if (!hash_equals($journal->current($head),$checkpoint)) {
                            throw new RuntimeException('Source drift since sealed baseline. Restore remains quarantined.');
                        }
                        $next=$journal->append($checkpoint,$head,true);
                        $this->publish($headPath,$next);
                        $result=['head'=>$next,'checkpoint_sha256'=>hash('sha256',$checkpoint)];
                    } elseif ($phase==='complete') {
                        $before=$journal->pendingCheckpoint($head);
                        $checkpoint=$barrier->capture($scope);
                        $count=$barrier->tombstones($before,$checkpoint,$scope);
                        $next=$journal->append($checkpoint,$head);
                        $this->publish($headPath,$next);
                        $result=['head'=>$next,'checkpoint_sha256'=>hash('sha256',$checkpoint),'tombstones'=>$count];
                    } else {
                        $checkpoint=$journal->currentForRestore($head,$restored);
                        if (!hash_equals($restored,hash('sha256',$barrier->capture($scope)))) {
                            throw new RuntimeException('Restored checkpoint differs from the independently pinned pre-erasure baseline.');
                        }
                        if ($this->head($headPath,$pin)!==$head) throw new RuntimeException('Current evidence changed.');
                        $result=$barrier->reconcile($checkpoint,hash('sha256',$checkpoint),$scope);
                    }
                }
            } finally {
                if (is_resource($lock)) fclose($lock);
            }
            $this->line(json_encode(['phase'=>$phase]+$result+['promotion_authorized'=>false],JSON_THROW_ON_ERROR));
            return self::SUCCESS;
        } catch (Throwable) {
            // No SQL, credentials, paths, journal keys, checkpoint contents or
            // exception messages can escape to operator logs or CI output.
            $this->error('Restore checkpoint operation refused or failed. Keep the restore quarantined.');
            return self::FAILURE;
        }
    }

    private function readPrivate(string $path,int $limit): string
    {
        clearstatcache(true,$path);
        $stat=@lstat($path);
        if (!$stat || ($stat['mode'] & 0170000)!==0100000 || ($stat['mode'] & 0777)!==0600
            || $stat['uid']!==posix_geteuid() || $stat['nlink']!==1
            || $stat['size']<1 || $stat['size']>$limit) {
            throw new RuntimeException('Invalid private restore evidence.');
        }
        $fp=fopen($path,'rb');
        if (!$fp) throw new RuntimeException('Cannot open evidence.');
        try {
            $opened=fstat($fp);
            $bytes=stream_get_contents($fp,$limit+1);
            $after=fstat($fp);
            clearstatcache(true,$path);
            $current=lstat($path);
            foreach (['dev','ino','size','mtime','ctime','mode','uid','nlink'] as $field) {
                if (!$opened || !$after || !$current || $opened[$field]!==$stat[$field]
                    || $after[$field]!==$stat[$field] || $current[$field]!==$stat[$field]) {
                    throw new RuntimeException('Private restore evidence changed.');
                }
            }
            if (!is_string($bytes)||strlen($bytes)!==$stat['size']) throw new RuntimeException('Incomplete evidence.');
            return $bytes;
        } finally {fclose($fp);}
    }

    private function head(string $path,string $pin): array
    {
        $head=json_decode($this->readPrivate($path,256),true,4,JSON_THROW_ON_ERROR);
        if (!is_array($head)||array_keys($head)!==['sequence','digest']
            || !is_int($head['sequence'])||$head['sequence']<1
            || !is_string($head['digest'])||!hash_equals($pin,$head['digest'])) {
            throw new RuntimeException('Independent head pin mismatch.');
        }
        return $head;
    }

    private function writerLock(string $path)
    {
        if (is_link($path)) throw new RuntimeException('Invalid evidence lock.');
        $old=umask(0077);
        try {$fp=fopen($path,'c+b');} finally {umask($old);}
        if (!$fp) throw new RuntimeException('Evidence lock unavailable.');
        $stat=fstat($fp);
        if (!$stat || ($stat['mode'] & 0170000)!==0100000 || ($stat['mode'] & 0777)!==0600
            || $stat['uid']!==posix_geteuid() || $stat['nlink']!==1 || !flock($fp,LOCK_EX|LOCK_NB)) {
            fclose($fp);
            throw new RuntimeException('Evidence writer not fenced.');
        }
        return $fp;
    }

    private function writeExclusive(string $path,string $bytes): void
    {
        $old=umask(0077);
        try {$fp=fopen($path,'xb');} finally {umask($old);}
        if (!$fp) throw new RuntimeException('Evidence file already exists or unavailable.');
        try {
            if (fwrite($fp,$bytes)!==strlen($bytes)||!fflush($fp)||!fsync($fp)) {
                throw new RuntimeException('Evidence durability failed.');
            }
        } finally {fclose($fp);}
    }

    private function publish(string $path,array $head): void
    {
        // Rehearsal acknowledgement only. A durable independent production
        // head service and crash-safe directory/replication acknowledgement
        // are separate operational requirements.
        $this->writeExclusive($path.'.next',json_encode($head,JSON_THROW_ON_ERROR));
        if (!rename($path.'.next',$path)) throw new RuntimeException('Cannot acknowledge rehearsal head.');
    }
}
