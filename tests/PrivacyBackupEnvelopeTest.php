<?php

declare(strict_types=1);

namespace Tests;

use App\Services\PrivacyBackupEnvelope;
use RuntimeException;

final class PrivacyBackupEnvelopeTest extends TestCase
{
    public function test_roundtrip_and_authenticated_rejection_without_overwrite(): void
    {
        $root = sys_get_temp_dir().'/rm-privacy-envelope-'.bin2hex(random_bytes(12));
        mkdir($root, 0700);
        foreach (['source', 'key', 'restore', 'wrong-key'] as $name) mkdir($root.'/'.$name, 0700);
        $plain = $root.'/source/backup.sql';
        $sealed = $plain.'.sealed';
        $bytes = random_bytes(1048576 + 137);
        file_put_contents($plain, $bytes);
        chmod($plain, 0600);
        $digest = hash('sha256', $bytes);
        $service = new PrivacyBackupEnvelope();
        try {
            $receipt = $service->seal($plain, $root.'/key', $digest, strlen($bytes));
            $this->assertTrue($receipt['authenticated']);
            $this->assertFalse($receipt['promotion_authorized']);
            $this->assertSame(hash_file('sha256', $sealed), $receipt['encrypted_sha256']);
            $this->assertSame($receipt, $service->verify($plain, $root.'/key', $digest, strlen($bytes), $root.'/restore'));
            $this->assertSame($bytes, file_get_contents($root.'/restore/backup.sql'));
            $original = file_get_contents($sealed);
            $reject = function (callable $fn): void {
                try { $fn(); } catch (RuntimeException) { $this->addToAssertionCount(1); return; }
                $this->fail('Invalid or already-existing artifact accepted.');
            };
            $reject(fn () => $service->seal($plain, $root.'/key', $digest, strlen($bytes)));
            $this->assertSame($original, file_get_contents($sealed));
            $reject(fn () => $service->verify($plain, $root.'/key', $digest, strlen($bytes), $root.'/restore'));
            $reject(fn () => $service->verify($plain, $root.'/key', str_repeat('f', 64), strlen($bytes)));
            $reject(fn () => $service->verify($plain, $root.'/key', $digest, strlen($bytes) + 1));
            file_put_contents($root.'/wrong-key/backup.key', random_bytes(32));
            chmod($root.'/wrong-key/backup.key', 0600);
            $reject(fn () => $service->verify($plain, $root.'/wrong-key', $digest, strlen($bytes)));
            $tampered = $original;
            $tampered[100] = chr(ord($tampered[100]) ^ 1);
            foreach ([$tampered, substr($original, 0, -1), $original."x"] as $invalid) {
                file_put_contents($sealed, $invalid);
                $reject(fn () => $service->verify($plain, $root.'/key', $digest, strlen($bytes)));
            }
            file_put_contents($sealed, $original);
            unlink($plain);
            $this->assertSame($receipt, $service->verify($plain, $root.'/key', $digest, strlen($bytes)));
        } finally {
            foreach ([$plain, $sealed, $root.'/key/backup.key', $root.'/restore/backup.sql', $root.'/wrong-key/backup.key'] as $file) {
                if (is_file($file)) unlink($file);
            }
            foreach (['source', 'key', 'restore', 'wrong-key'] as $name) rmdir($root.'/'.$name);
            rmdir($root);
        }
    }
}
