<?php

declare(strict_types=1);

namespace App\Services;

use stdClass;

/**
 * Operator-owned local artifacts only. PHP streams do not expose openat/O_NOFOLLOW
 * or nanosecond stat fields: require private directories, reject links before open,
 * compare open descriptors and path identities before/after, and trust no concurrent
 * mutation by the operator's own UID. No subprocess, network or database access.
 */
final class HistoricalQaPrivateEvidence
{
    private const FILES = ['receipt.json','source.json','restore.json','current.json','backup.sql'];
    private array $directoryStat;
    private array $signatures = [];
    private int $uid;

    public function __construct(private string $directory)
    {
        HistoricalQaBackupEvidence::require(function_exists('posix_geteuid'), 'POSIX ownership verification unavailable.');
        $this->uid = posix_geteuid();
        clearstatcache(true);
        $root = realpath(base_path());
        HistoricalQaBackupEvidence::require($root !== false && str_starts_with($directory,'/')
            && realpath($directory) === $directory && $directory !== $root
            && !str_starts_with($directory,$root.'/'), 'Canonical private directory outside repository required.');
        $stat = @lstat($directory);
        HistoricalQaBackupEvidence::require(is_array($stat) && ($stat['mode'] & 0177777) === 0040700
            && $stat['uid'] === $this->uid, 'Evidence directory must be operator-owned and mode 0700.');
        $this->directoryStat = $this->signature($stat);
    }

    public function json(string $name): array
    {
        HistoricalQaBackupEvidence::require($name !== 'backup.sql', 'Invalid metadata artifact.');
        [$hash, , $raw] = $this->read($name,true);
        $decoded = json_decode($raw,false,64,JSON_THROW_ON_ERROR);
        HistoricalQaBackupEvidence::require($decoded instanceof stdClass,'Expected JSON object.');
        // json_decode silently overwrites duplicate keys. Scan the validated JSON
        // tokens and compare decoded keys in each object (including escaped keys).
        $stack = [];
        $offset = 0;
        $pending = null;
        $pattern = '~"(?:[^"\\\\]++|\\\\.)*"|[{}\[\]:,]~s';
        while (($matched = preg_match($pattern,$raw,$m,PREG_OFFSET_CAPTURE,$offset)) === 1) {
            [$token,$position] = $m[0];
            $offset = $position + strlen($token);
            if ($token === '{' || $token === '[') {
                $stack[] = $token === '{' ? [] : null;
            } elseif ($token === '}' || $token === ']') {
                array_pop($stack);
            } elseif ($token === ':') {
                $i = count($stack)-1;
                HistoricalQaBackupEvidence::require($pending !== null && isset($stack[$i]),'Invalid JSON key.');
                $key = json_decode($pending,true,64,JSON_THROW_ON_ERROR);
                HistoricalQaBackupEvidence::require(!array_key_exists($key,$stack[$i]),'Duplicate JSON field.');
                $stack[$i][$key] = true;
            }
            $pending = str_starts_with($token,'"') ? $token : null;
        }
        HistoricalQaBackupEvidence::require($matched === 0 && $stack === [],'Invalid JSON token stream.');
        return [$decoded,$hash];
    }

    public function dump(): array
    {
        return $this->read('backup.sql',false);
    }

    private function read(string $name, bool $metadata): array
    {
        HistoricalQaBackupEvidence::require(in_array($name,self::FILES,true),'Unknown evidence artifact.');
        $this->checkDirectory();
        $path = $this->directory.'/'.$name;
        clearstatcache(true,$path);
        $stat = @lstat($path);
        HistoricalQaBackupEvidence::require(is_array($stat) && ($stat['mode'] & 0177777) === 0100600
            && $stat['nlink'] === 1 && $stat['uid'] === $this->uid && $stat['size'] > 0
            && (!$metadata || $stat['size'] <= 2*1024*1024), 'Evidence artifact must be a bounded private regular file.');
        $expected = $this->signature($stat);
        $stream = @fopen($path,'rb');
        HistoricalQaBackupEvidence::require(is_resource($stream),'Unreadable evidence artifact.');
        try {
            HistoricalQaBackupEvidence::require($expected === $this->signature(fstat($stream)),'Evidence artifact replaced before opening.');
            $hash = hash_init('sha256');
            $bytes = 0;
            $raw = '';
            while (!feof($stream)) {
                $chunk = fread($stream,1048576);
                HistoricalQaBackupEvidence::require($chunk !== false && ($chunk !== '' || feof($stream)), 'Incomplete evidence read.');
                $bytes += strlen($chunk);
                HistoricalQaBackupEvidence::require($bytes <= $stat['size'],'Evidence artifact grew while reading.');
                hash_update($hash,$chunk);
                if ($metadata) $raw .= $chunk;
            }
            HistoricalQaBackupEvidence::require($bytes === $stat['size'] && $expected === $this->signature(fstat($stream)),
                'Evidence artifact changed while reading.');
            $this->signatures[$name] = $expected;
            $this->unchanged();
            return [hash_final($hash),$bytes,$raw];
        } finally {
            fclose($stream);
        }
    }

    private function signature(array|false $stat): array
    {
        HistoricalQaBackupEvidence::require(is_array($stat),'Unable to stat evidence.');
        return array_intersect_key($stat,array_flip(['dev','ino','mode','uid','gid','nlink','size','mtime','ctime']));
    }

    private function checkDirectory(): void
    {
        clearstatcache(true);
        HistoricalQaBackupEvidence::require(realpath($this->directory) === $this->directory
            && $this->signature(@lstat($this->directory)) === $this->directoryStat,'Evidence directory changed.');
    }

    public function unchanged(): void
    {
        $this->checkDirectory();
        foreach ($this->signatures as $name=>$signature) {
            $path = $this->directory.'/'.$name;
            clearstatcache(true,$path);
            HistoricalQaBackupEvidence::require($signature === $this->signature(@lstat($path)),'Evidence artifact replaced or changed.');
        }
    }
}
