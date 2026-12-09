<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

/** Change only the existing explicit flag. Never return environment contents. */
final class BackupProfileFlagFile
{
    public static function enable(string $path): void
    {
        clearstatcache(true,$path);
        $before=@lstat($path);
        if (!is_array($before) || ($before['mode'] & 0170000)!==0100000
            || $before['nlink']!==1 || realpath($path)!==$path || $before['size']>1048576) {
            throw new RuntimeException('Backup flag file refused.');
        }
        $file=@fopen($path,'r+b');
        if (!$file) throw new RuntimeException('Backup flag file unavailable.');
        try {
            if (!flock($file,LOCK_EX|LOCK_NB)) throw new RuntimeException('Backup flag file busy.');
            $opened=fstat($file);
            if (!$opened || $before['dev']!==$opened['dev'] || $before['ino']!==$opened['ino']
                || $opened['nlink']!==1 || $opened['size']>1048576) throw new RuntimeException('Backup flag file changed.');
            $bytes=stream_get_contents($file,1048577);
            if (!is_string($bytes) || strlen($bytes)!==$opened['size']) throw new RuntimeException('Backup flag file unreadable.');
            $key='RMARCHIV_BACKUP_PROFILE_ENABLED';
            if (preg_match_all('/^\h*(?:export\h+)?'. $key .'\h*=/m',$bytes)!==1
                || preg_match('/^'.$key.'=(false)\r?$/m',$bytes,$match,PREG_OFFSET_CAPTURE)!==1) {
                throw new RuntimeException('Explicit disabled Backup flag required.');
            }
            $offset=$match[1][1];
            // Equal-length edit preserves the inode, owner, mode and other bytes.
            $next=substr_replace($bytes,'true ',$offset,5);
            $oldConfig=\Dotenv\Dotenv::parse($bytes);
            $newConfig=\Dotenv\Dotenv::parse($next);
            if (($oldConfig[$key]??null)!=='false' || ($newConfig[$key]??null)!=='true') {
                throw new RuntimeException('Backup flag parse refused.');
            }
            unset($oldConfig[$key],$newConfig[$key]);
            if ($oldConfig!==$newConfig) throw new RuntimeException('Unrelated environment change refused.');
            clearstatcache(true,$path);
            $current=@lstat($path);
            if (!$current || $current['dev']!==$opened['dev'] || $current['ino']!==$opened['ino']
                || $current['mode']!==$opened['mode'] || $current['nlink']!==1
                || $current['size']!==$opened['size'] || $current['mtime']!==$opened['mtime']
                || $current['ctime']!==$opened['ctime']) throw new RuntimeException('Backup flag file changed.');
            rewind($file);
            if (stream_get_contents($file)!==$bytes || fseek($file,$offset)!==0
                || fwrite($file,'true ')!==5 || !fflush($file) || !fsync($file)) {
                throw new RuntimeException('Backup flag update incomplete. Verify configuration before use.');
            }
            rewind($file);
            if (stream_get_contents($file)!==$next) throw new RuntimeException('Backup flag verification failed.');
        } catch (\Throwable) {
            // Dotenv parse errors can include the input. Do not retain them.
            throw new RuntimeException('Backup flag operation refused or failed. Verify state.');
        } finally {
            fclose($file);
        }
    }
}
