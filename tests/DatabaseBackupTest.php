<?php

declare(strict_types=1);

namespace Tests;

use App\Services\DatabaseBackup;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseBackupTest extends TestCase
{
    public function test_private_options_file_is_removed_on_success_and_failure(): void
    {
        $config=['driver'=>'mysql','host'=>'127.0.0.1','port'=>3306,
            'username'=>'synthetic','password'=>bin2hex(random_bytes(16)).'#"\\'];
        $seen=null;
        DatabaseBackup::withOptions($config,function ($path) use (&$seen,$config) {
            $seen=$path;
            $this->assertSame(0600,fileperms($path)&0777);
            $this->assertSame(0700,fileperms(dirname($path))&0777);
            $this->assertTrue(str_starts_with($path,'/dev/shm/rmarchiv-db-backup-'));
            $this->assertTrue(str_contains(file_get_contents($path),
                'password='.DatabaseBackup::optionValue($config['password'])."\n"));
            $this->assertArrayNotHasKey('MYSQL_PWD',DatabaseBackup::childEnvironment());
            $this->assertArrayNotHasKey('DB_PASSWORD',DatabaseBackup::childEnvironment());
        });
        $this->assertFileDoesNotExist($seen);
        $this->assertDirectoryDoesNotExist(dirname($seen));
        try {
            DatabaseBackup::withOptions($config,function ($path) use (&$seen) {
                $seen=$path;
                throw new RuntimeException('Synthetic failure.');
            });
            $this->fail('Failure swallowed.');
        } catch (RuntimeException $e) {
            $this->assertSame('Synthetic failure.',$e->getMessage());
        }
        $this->assertFileDoesNotExist($seen);
        $this->assertDirectoryDoesNotExist(dirname($seen));
        $this->assertSame('"a\\\\b\\"#c"',DatabaseBackup::optionValue('a\\b"#c'));
        $this->expectException(RuntimeException::class);
        DatabaseBackup::optionValue("synthetic\n[client]");
    }

    public function test_consistency_requires_only_innodb_and_no_other_objects(): void
    {
        $ok=['tables'=>['a','b'],'engines'=>['InnoDB'=>2],'objects'=>0];
        $this->assertTrue(DatabaseBackup::consistent($ok));
        $this->assertFalse(DatabaseBackup::consistent(array_replace($ok,['engines'=>['InnoDB'=>1,'MyISAM'=>1]])));
        $this->assertFalse(DatabaseBackup::consistent(array_replace($ok,['objects'=>1])));
        $this->assertFalse(DatabaseBackup::consistent(array_replace($ok,['tables'=>[]])));
    }

    public function test_gzip_readability_and_exact_table_set_and_footer(): void
    {
        $dir=sys_get_temp_dir().'/rm-backup-test-'.bin2hex(random_bytes(8));
        mkdir($dir,0700);
        $path=$dir.'/dump.sql.gz';
        try {
            $valid="CREATE TABLE \x60alpha\x60 (\n  id int\n);\nINSERT INTO \x60alpha\x60 VALUES (1);\n-- Dump completed on 2026-12-08 12:00:00\n";
            file_put_contents($path,gzencode($valid));chmod($path,0600);
            DatabaseBackup::inspectDump($path,['alpha']);
            $this->addToAssertionCount(1);
            foreach ([['alpha','beta'],['beta']] as $tables) {
                try {DatabaseBackup::inspectDump($path,$tables);$this->fail('Incomplete table set accepted.');}
                catch (RuntimeException) {$this->addToAssertionCount(1);}
            }
            foreach ([gzencode(str_replace('-- Dump completed on','-- Missing completion',$valid)),substr(gzencode($valid),0,-5)] as $bad) {
                file_put_contents($path,$bad);
                clearstatcache(true,$path);
                try {DatabaseBackup::inspectDump($path,['alpha']);$this->fail('Incomplete gzip accepted.');}
                catch (RuntimeException) {$this->addToAssertionCount(1);}
            }
        } finally {unlink($path);rmdir($dir);}
    }
}
