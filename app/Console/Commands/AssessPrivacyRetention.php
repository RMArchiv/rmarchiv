<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupRetentionInventory;
use App\Support\DevRestoreRehearsalTarget;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/** Offline assessment only. Never opens a backup, touches storage or authorizes cleanup. */
final class AssessPrivacyRetention extends Command
{
    protected $signature='privacy:retention-assess
        {manifest : Private retention-inventory.json file}
        {--expected-sha256= : Independent manifest digest}
        {--expected-targets-sha256= : Independently retained complete target-list digest}
        {--expected-revision= : Exact tested DEV revision}';

    protected $description='Assess a private independently pinned R1 inventory declaration without backup access or cleanup';

    private function readPrivate(string $path): string
    {
        DevRestoreRehearsalTarget::privateDirectory(dirname($path));
        $s=@lstat($path);
        if (basename($path)!=='retention-inventory.json' || realpath($path)!==$path
            || !$s || ($s['mode']&0170000)!==0100000 || ($s['mode']&0777)!==0600
            || $s['uid']!==posix_geteuid() || $s['nlink']!==1
            || $s['size']<1 || $s['size']>32*1024*1024) {
            throw new RuntimeException('Invalid private manifest.');
        }
        $directoryReadOnly=null;
        $fileReadOnly=null;
        foreach (@file('/proc/self/mountinfo',FILE_IGNORE_NEW_LINES)?:[] as $line) {
            $fields=explode(' ',$line);
            $ro=in_array('ro',explode(',',$fields[5]??''),true);
            if (($fields[4]??null)===dirname($path)) $directoryReadOnly=$ro;
            if (($fields[4]??null)===$path) $fileReadOnly=$ro;
        }
        if (($fileReadOnly??$directoryReadOnly)!==true) {
            throw new RuntimeException('Read-only private manifest mount required.');
        }
        $fp=fopen($path,'rb');
        if (!$fp) throw new RuntimeException('Cannot open private manifest.');
        try {
            $opened=fstat($fp);
            $bytes=stream_get_contents($fp,32*1024*1024+1);
            $after=fstat($fp);
            clearstatcache(true,$path);
            $current=lstat($path);
            foreach (['dev','ino','size','mtime','ctime','mode','uid','nlink'] as $field) {
                if (!$opened || !$after || !$current || $opened[$field]!==$s[$field]
                    || $after[$field]!==$s[$field] || $current[$field]!==$s[$field]) {
                    throw new RuntimeException('Private manifest changed.');
                }
            }
            if (!is_string($bytes)||strlen($bytes)!==$s['size']) throw new RuntimeException('Incomplete private manifest.');
            return $bytes;
        } finally {fclose($fp);}
    }

    public function handle(BackupRetentionInventory $inventory): int
    {
        try {
            if ($this->option('env')!==null) throw new RuntimeException('Unsupported context.');
            DevRestoreRehearsalTarget::assertOfflineContext((string)$this->option('expected-revision'));
            $receipt=$inventory->assessManifest($this->readPrivate((string)$this->argument('manifest')),
                (string)$this->option('expected-sha256'),(string)$this->option('expected-targets-sha256'),time());
            $this->line(json_encode($receipt,JSON_THROW_ON_ERROR));
            return $receipt['declared_inventory_pass'] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Retention assessment refused or failed. No backup access or cleanup authorized.');
            return self::FAILURE;
        }
    }
}
