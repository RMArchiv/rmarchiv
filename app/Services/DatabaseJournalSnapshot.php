<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\DevRestoreRehearsalTarget;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/** Separately retained, authenticated snapshot of the current same-DB journal. */
final class DatabaseJournalSnapshot
{
    private const NAME='current-db-journal.sealed';
    private const MAX=64*1024*1024;

    public function capture(string $directory): array
    {
        $directory=DevRestoreRehearsalTarget::privateDirectory($directory);
        $journal=app(DatabaseErasureJournal::class);
        $rows=$journal->snapshot();
        $head=$journal->head($rows);
        $sealed=Crypt::encryptString(json_encode(['version'=>1,'rows'=>$rows],JSON_THROW_ON_ERROR));
        if (strlen($sealed)>self::MAX) throw new RuntimeException('Journal snapshot capacity exceeded.');
        $path=$directory.'/'.self::NAME;
        $old=umask(0077);
        try {$fp=@fopen($path,'xb');} finally {umask($old);}
        if (!$fp) throw new RuntimeException('Journal snapshot already exists or unavailable.');
        try {
            if (fwrite($fp,$sealed)!==strlen($sealed)||!fflush($fp)||!fsync($fp)) {
                throw new RuntimeException('Journal snapshot write failed.');
            }
        } finally {fclose($fp);}
        $digest=hash('sha256',$sealed);
        if ($this->read($directory,$digest,$head['sequence'],$head['digest'],false)!==$rows) {
            throw new RuntimeException('Journal snapshot readback mismatch.');
        }
        // This is an independently retainable pin, not proof it remains latest.
        return ['head'=>$head,'snapshot_sha256'=>$digest,'bytes'=>strlen($sealed),'promotion_authorized'=>false];
    }

    public function read(string $directory,string $sha,int $sequence,string $digest,bool $requireReadOnly): array
    {
        $directory=DevRestoreRehearsalTarget::privateDirectory($directory);
        $path=$directory.'/'.self::NAME;
        if (!preg_match('/\A[a-f0-9]{64}\z/',$sha)||!preg_match('/\A[a-f0-9]{64}\z/',$digest)||$sequence<0) {
            throw new RuntimeException('Independent current journal pins required.');
        }
        if ($requireReadOnly) {
            $dirMode=null;$fileMode=null;
            foreach (@file('/proc/self/mountinfo',FILE_IGNORE_NEW_LINES)?:[] as $line) {
                $fields=explode(' ',$line);
                $ro=in_array('ro',explode(',',$fields[5]??''),true);
                if (($fields[4]??null)===$directory) $dirMode=$ro;
                if (($fields[4]??null)===$path) $fileMode=$ro;
            }
            if (($fileMode??$dirMode)!==true) throw new RuntimeException('Current evidence must be mounted read-only.');
        }
        $s=@lstat($path);
        if (!$s||realpath($path)!==$path||($s['mode']&0170000)!==0100000
            ||($s['mode']&0777)!==0600||$s['uid']!==posix_geteuid()||$s['nlink']!==1
            ||$s['size']<1||$s['size']>self::MAX) throw new RuntimeException('Invalid private journal snapshot.');
        $fp=@fopen($path,'rb');
        if (!$fp) throw new RuntimeException('Cannot open journal snapshot.');
        try {
            $opened=fstat($fp);
            $sealed=stream_get_contents($fp,self::MAX+1);
            $after=fstat($fp);
            clearstatcache(true,$path);
            $current=lstat($path);
            foreach (['dev','ino','size','mtime','ctime','mode','uid','nlink'] as $field) {
                if (!$opened||!$after||!$current||$opened[$field]!==$s[$field]
                    ||$after[$field]!==$s[$field]||$current[$field]!==$s[$field]) {
                    throw new RuntimeException('Journal snapshot changed.');
                }
            }
        } finally {fclose($fp);}
        if (!is_string($sealed)||strlen($sealed)!==$s['size']||!hash_equals($sha,hash('sha256',$sealed))) {
            throw new RuntimeException('Journal snapshot digest mismatch.');
        }
        $decoded=json_decode(Crypt::decryptString($sealed),true,12,JSON_THROW_ON_ERROR);
        if (!is_array($decoded)||array_keys($decoded)!==['version','rows']
            ||$decoded['version']!==1||!is_array($decoded['rows'])) throw new RuntimeException('Invalid journal snapshot.');
        $journal=app(DatabaseErasureJournal::class);
        $rows=$journal->validate($decoded['rows']);
        if ($journal->head($rows)!==['sequence'=>$sequence,'digest'=>$digest]) {
            throw new RuntimeException('Independent latest journal head mismatch.');
        }
        return $rows;
    }
}
