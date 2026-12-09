<?php

declare(strict_types=1);

namespace Tests;

use App\Services\BackupProfileFlagFile;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BackupProfileFlagFileTest extends TestCase
{
    private string $dir;
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir=sys_get_temp_dir().'/rm-backup-flag-'.bin2hex(random_bytes(8));
        mkdir($this->dir,0700);
        $this->path=$this->dir.'/.env';
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*',GLOB_NOSORT)?:[] as $path) unlink($path);
        if (is_file($this->path) || is_link($this->path)) unlink($this->path);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_only_flag_bytes_change_and_file_identity_and_mode_are_preserved(): void
    {
        foreach (["\n","\r\n"] as $eol) {
            $before='SYNTHETIC_PASSWORD="not-a-real-credential#test"'.$eol
                .'RMARCHIV_BACKUP_PROFILE_ENABLED=false'.$eol
                .'SYNTHETIC_OTHER=value'.$eol;
            file_put_contents($this->path,$before);
            chmod($this->path,0640);
            clearstatcache(true,$this->path);
            $stat=stat($this->path);
            BackupProfileFlagFile::enable($this->path);
            $after=file_get_contents($this->path);
            $this->assertSame(str_replace('ENABLED=false','ENABLED=true ',$before),$after);
            $this->assertSame('true',\Dotenv\Dotenv::parse($after)['RMARCHIV_BACKUP_PROFILE_ENABLED']);
            clearstatcache(true,$this->path);
            $now=stat($this->path);
            foreach (['dev','ino','uid','gid','mode','size'] as $key) $this->assertSame($stat[$key],$now[$key]);
        }
    }

    public function test_missing_duplicate_enabled_and_malformed_flags_fail_without_changes(): void
    {
        foreach ([
            "SYNTHETIC_OTHER=fixture\n",
            "RMARCHIV_BACKUP_PROFILE_ENABLED=false\nRMARCHIV_BACKUP_PROFILE_ENABLED=false\n",
            "RMARCHIV_BACKUP_PROFILE_ENABLED=true\n",
            "RMARCHIV_BACKUP_PROFILE_ENABLED=\"false\"\n",
            "SYNTHETIC_OTHER=\"unterminated\nRMARCHIV_BACKUP_PROFILE_ENABLED=false\n",
            "RMARCHIV_BACKUP_PROFILE_ENABLED=false\nSYNTHETIC_OTHER=\${RMARCHIV_BACKUP_PROFILE_ENABLED}\n",
        ] as $before) {
            file_put_contents($this->path,$before);
            try {
                BackupProfileFlagFile::enable($this->path);
                $this->fail('Invalid fixture accepted.');
            } catch (RuntimeException $e) {
                $this->assertSame('Backup flag operation refused or failed. Verify state.',$e->getMessage());
            }
            $this->assertSame($before,file_get_contents($this->path));
        }
    }

    public function test_link_and_locked_file_are_refused(): void
    {
        $other=$this->dir.'/other';
        $before="RMARCHIV_BACKUP_PROFILE_ENABLED=false\n";
        file_put_contents($other,$before);
        symlink($other,$this->path);
        try {
            BackupProfileFlagFile::enable($this->path);
            $this->fail('Symlink accepted.');
        } catch (RuntimeException $e) {
            $this->assertSame('Backup flag file refused.',$e->getMessage());
        }
        unlink($this->path);
        link($other,$this->path);
        try {
            BackupProfileFlagFile::enable($this->path);
            $this->fail('Hard link accepted.');
        } catch (RuntimeException $e) {
            $this->assertSame('Backup flag file refused.',$e->getMessage());
        }
        unlink($this->path);
        file_put_contents($this->path,$before);
        $handle=fopen($this->path,'r+b');
        try {
            $this->assertTrue(flock($handle,LOCK_EX|LOCK_NB));
            try {
                BackupProfileFlagFile::enable($this->path);
                $this->fail('Locked file accepted.');
            } catch (RuntimeException $e) {
                $this->assertSame('Backup flag operation refused or failed. Verify state.',$e->getMessage());
            }
            $this->assertSame($before,file_get_contents($this->path));
        } finally {
            fclose($handle);
        }
    }
}
