<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Private registry sidecar and pinned recovery, including the bounded approved message copy. */
final class HistoricalMediaBackup
{
    public const FILE='historical-media-policy.json';
    private const MAX_BYTES=4194304;

    private static function require(bool $ok): void
    {
        if (!$ok) throw new RuntimeException('Historical media backup verification failed.');
    }

    public function capture(string $directory): array
    {
        $registry=app(HistoricalMediaBindings::class);
        $bytes=$registry->snapshot();
        $bindings=$registry->decodeSnapshot($bytes);
        $path=$directory.'/'.self::FILE;
        DatabaseBackup::privateDirectory($directory);
        $old=umask(0077);
        try {
            $fp=@fopen($path,'xb');
            self::require(is_resource($fp));
            try {
                self::require(fwrite($fp,$bytes)===strlen($bytes) && fflush($fp) && fsync($fp));
            } finally {fclose($fp);}
        } finally {umask($old);}
        $meta=['bytes'=>strlen($bytes),'sha256'=>hash('sha256',$bytes),'bindings'=>count($bindings)];
        $this->verifiedBytes($directory,$meta);
        return $meta;
    }

    private function verifiedBytes(string $directory,array $meta): string
    {
        self::require(array_keys($meta)===['bytes','sha256','bindings']
            && is_int($meta['bytes']) && $meta['bytes']>0 && $meta['bytes']<=self::MAX_BYTES
            && is_string($meta['sha256']) && preg_match('/\A[0-9a-f]{64}\z/',$meta['sha256'])===1
            && is_int($meta['bindings']) && $meta['bindings']>=0 && $meta['bindings']<=10000);
        DatabaseBackup::privateDirectory($directory);
        $path=$directory.'/'.self::FILE;
        clearstatcache(true,$path);
        $stat=@lstat($path);
        self::require(is_array($stat) && ($stat['mode']&0170000)===0100000
            && ($stat['mode']&0777)===0600 && $stat['uid']===posix_geteuid()
            && $stat['nlink']===1 && $stat['size']===$meta['bytes'] && realpath($path)===$path);
        $fp=@fopen($path,'rb');
        self::require(is_resource($fp));
        try {
            $before=fstat($fp);
            self::require(is_array($before) && $before['dev']===$stat['dev'] && $before['ino']===$stat['ino']);
            $bytes=stream_get_contents($fp,self::MAX_BYTES+1);
            $after=fstat($fp);
            clearstatcache(true,$path);
            $current=@lstat($path);
            self::require(is_string($bytes) && strlen($bytes)===$meta['bytes']
                && is_array($after) && is_array($current) && $after['size']===$stat['size']
                && $after['mtime']===$stat['mtime'] && $after['ctime']===$stat['ctime']
                && $current['dev']===$stat['dev'] && $current['ino']===$stat['ino']
                && $current['nlink']===1 && hash_equals($meta['sha256'],hash('sha256',$bytes)));
            self::require(count(app(HistoricalMediaBindings::class)->decodeSnapshot($bytes))===$meta['bindings']);
            return $bytes;
        } finally {fclose($fp);}
    }

    public function verify(string $directory,array $meta): void
    {
        $this->verifiedBytes($directory,$meta);
    }

    /** No replacement of a different register, even if the backup is valid. */
    public function recover(string $directory,array $meta,string $expectedCurrentSha): bool
    {
        self::require(preg_match('/\A[0-9a-f]{64}\z/',$expectedCurrentSha)===1);
        $bytes=$this->verifiedBytes($directory,$meta);
        self::require(hash_equals($expectedCurrentSha,hash('sha256',$bytes)));
        $registry=app(HistoricalMediaBindings::class);
        $created=$registry->publish($registry->decodeSnapshot($bytes));
        self::require(hash_equals($bytes,$registry->snapshot()));
        return $created;
    }

    /** Actual reconstruction in a separate disposable private directory. */
    public function rehearse(string $directory,array $meta): void
    {
        self::require(HistoricalMediaBindings::isolatedTest() && getenv('GITHUB_ACTIONS')==='true');
        $key='filesystems.disks.historical_media_policy.root';
        $original=config($key);
        $source=app(HistoricalMediaBindings::class)->snapshot();
        $scratch=dirname($directory).'/.policy-restore-'.bin2hex(random_bytes(16));
        self::require(!file_exists($scratch) && !is_link($scratch));
        config([$key=>$scratch]);
        try {
            self::require($this->recover($directory,$meta,$meta['sha256']));
            self::require(hash_equals(hash('sha256',app(HistoricalMediaBindings::class)->snapshot()),$meta['sha256']));
            self::require(!$this->recover($directory,$meta,$meta['sha256']));
        } finally {
            config([$key=>$original]);
            if (is_dir($scratch)) {
                if (is_file($scratch.'/bindings.json')) self::require(@unlink($scratch.'/bindings.json'));
                self::require(@rmdir($scratch));
            }
        }
        self::require(hash_equals($source,app(HistoricalMediaBindings::class)->snapshot()));
    }
}
