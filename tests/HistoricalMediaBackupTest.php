<?php

declare(strict_types=1);

namespace Tests;

use App\Services\HistoricalMediaBackup;
use App\Services\HistoricalMediaBindings;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class HistoricalMediaBackupTest extends TestCase
{
    private function refused(callable $action): void
    {
        try {$action();$this->fail('Invalid registry recovery accepted.');}
        catch (RuntimeException) {$this->addToAssertionCount(1);}
    }

    public function test_private_sidecar_validates_and_restores_only_the_current_pinned_policy(): void
    {
        $root=Storage::disk('local')->path('policy');
        $bundle=Storage::disk('local')->path('bundle');
        config(['filesystems.disks.historical_media_policy.root'=>$root]);
        $registry=app(HistoricalMediaBindings::class);
        $service=app(HistoricalMediaBackup::class);
        $this->assertTrue(mkdir($bundle,0700));
        $path=$bundle.'/'.HistoricalMediaBackup::FILE;
        $this->refused(fn()=>$service->capture($bundle));
        $this->assertFileDoesNotExist($path);
        $old=[hash('sha256','synthetic-private.png')=>['kind'=>'message','context_id'=>1,'identity'=>str_repeat('a',64)]];
        $this->assertTrue($registry->publish($old));
        $original=$registry->snapshot();
        $meta=$service->capture($bundle);
        $this->assertSame(['bytes'=>strlen($original),'sha256'=>hash('sha256',$original),'bindings'=>1],$meta);
        $this->assertSame(0600,fileperms($path)&0777);
        $this->assertSame($original,file_get_contents($path));
        $service->verify($bundle,$meta);
        $this->refused(fn()=>$service->capture($bundle));
        $this->assertSame($original,file_get_contents($path));
        $this->assertTrue(unlink($root.'/bindings.json'));
        $this->refused(fn()=>$service->recover($bundle,$meta,str_repeat('0',64)));
        $this->assertFileDoesNotExist($root.'/bindings.json');
        file_put_contents($path,$original.'x');
        $this->refused(fn()=>$service->recover($bundle,$meta,$meta['sha256']));
        $this->assertFileDoesNotExist($root.'/bindings.json');
        file_put_contents($path,$original);
        $this->assertTrue(link($path,$bundle.'/link.json'));
        $this->refused(fn()=>$service->verify($bundle,$meta));
        unlink($bundle.'/link.json');
        $this->assertTrue($service->recover($bundle,$meta,$meta['sha256']));
        $this->assertSame($old,$registry->read(true));
        $this->assertFalse($service->recover($bundle,$meta,$meta['sha256']));
        // Simulate a later independently approved policy in a disposable root.
        unlink($root.'/bindings.json');
        $new=$old+[hash('sha256','synthetic-new.png')=>['kind'=>'news','context_id'=>2,'identity'=>str_repeat('b',64)]];
        $this->assertTrue($registry->publish($new));
        $current=$registry->snapshot();
        $this->refused(fn()=>$service->recover($bundle,$meta,hash('sha256',$current)));
        $this->refused(fn()=>$service->recover($bundle,$meta,$meta['sha256']));
        $this->assertSame($current,$registry->snapshot());
        $this->assertSame($original,file_get_contents($path));
        // Missing and linked sidecar refused, even with correct manifest pin.
        unlink($path);
        $this->refused(fn()=>$service->verify($bundle,$meta));
        $this->assertTrue(symlink($root.'/bindings.json',$path));
        $this->refused(fn()=>$service->verify($bundle,$meta));
        unlink($path);
        $this->assertSame($current,$registry->snapshot());
    }
}
