<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\DevRestoreRehearsalTarget;
use RuntimeException;

/**
 * L1 disposable CI/DEV-clone rehearsal journal, not an active erasure writer.
 * The caller must retain the latest acknowledged head independently of this file
 * and the database. A valid older head is not evidence of freshness.
 */
final class IsolatedErasureJournal
{
    private const MAX_RECORD = 48 * 1024 * 1024;
    private const MAX_JOURNAL = 96 * 1024 * 1024;

    public function __construct(private string $path, private string $key, private string $scope,
        private ?DevRestoreRehearsalTarget $devTarget=null)
    {
        if (strlen($key)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES
            || !preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/',$scope)
            || !preg_match('/\A[a-z0-9-]+\.journal\z/',basename($path))) {
            throw new RuntimeException('Invalid isolated journal identity.');
        }
        if ($devTarget!==null) {
            $devTarget->connection();
            DevRestoreRehearsalTarget::privateDirectory(dirname($path));
            return;
        }
        $root = realpath((string) getenv('RUNNER_TEMP'));
        if (!app()->runningInConsole() || !app()->environment('testing')
            || getenv('GITHUB_ACTIONS') !== 'true' || getenv('RMARCHIV_TEST_ISOLATED') !== '1'
            || getenv('RMARCHIV_RESTORE_CI') !== '1' || !$root
            || !in_array(dirname($path),[$root.'/rm-erasure-journal',$root.'/rm-native-erasure-journal'],true)
            || !preg_match('/\A[a-z0-9-]+\.journal\z/', basename($path))
            || realpath(dirname($path)) !== dirname($path)
            || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES
            || !preg_match('/\A[a-z0-9][a-z0-9-]{0,63}\z/', $scope)) {
            throw new RuntimeException('Journal restricted to disposable CI.');
        }
    }

    private function locked(bool $write, callable $fn): mixed
    {
        if ($this->devTarget!==null) $this->devTarget->connection();
        if (is_link($this->path) || (file_exists($this->path) && !is_file($this->path))) {
            throw new RuntimeException('Invalid journal file.');
        }
        $old = umask(0077);
        try {
            $fp = fopen($this->path, $write ? 'c+b' : 'rb');
        } finally {
            umask($old);
        }
        if (!$fp) throw new RuntimeException('Missing journal. Restore remains quarantined.');
        try {
            if (!flock($fp, $write ? LOCK_EX : LOCK_SH)) throw new RuntimeException('Journal lock failed.');
            return $fn($fp);
        } finally {
            fclose($fp);
        }
    }

    private function scan($fp, ?string $restoredCheckpoint = null): array
    {
        $stat = fstat($fp);
        if (!$stat || $stat['size'] > self::MAX_JOURNAL || ($stat['mode'] & 0077) !== 0 || $stat['nlink'] !== 1) {
            throw new RuntimeException('Invalid journal file.');
        }
        rewind($fp);
        $head = null;
        $previous = null;
        $checkpoint = null;
        $pending = false;
        $matched = false;
        while (($line = fgets($fp, self::MAX_RECORD + 1)) !== false) {
            if (!str_ends_with($line, "\n")) throw new RuntimeException('Incomplete journal record. Restore remains quarantined.');
            $raw = base64_decode(rtrim($line, "\n"), true);
            if ($raw === false || strlen($raw) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
                throw new RuntimeException('Invalid journal record.');
            }
            $nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->key);
            if ($plain === false) throw new RuntimeException('Invalid journal authentication.');
            try {
                $row = json_decode($plain, true, 10, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                throw new RuntimeException('Invalid journal record.');
            }
            $sequence = ($head['sequence'] ?? 0) + 1;
            if (!is_array($row) || array_keys($row) !== ['scope','sequence','previous','pending','checkpoint']
                || $row['scope'] !== $this->scope || $row['sequence'] !== $sequence
                || $row['previous'] !== ($head['digest'] ?? null) || !is_string($row['checkpoint'])
                || !is_bool($row['pending']) || $row['pending'] !== ($head !== null && !$pending)) {
                throw new RuntimeException('Invalid journal chain.');
            }
            $checkpoint = $row['checkpoint'];
            $pending = $row['pending'];
            if (!$pending && $restoredCheckpoint !== null && hash_equals($restoredCheckpoint,hash('sha256',$checkpoint))) {
                $matched = true;
            }
            $previous = $head;
            $head = ['sequence'=>$sequence, 'digest'=>hash('sha256', $raw)];
        }
        if (!feof($fp)) throw new RuntimeException('Journal read failed.');
        return [$head, $previous, $checkpoint, $pending, $matched];
    }

    /**
     * Append a minimal account-state checkpoint. An exact retry after a complete
     * append but before independent head acknowledgement returns the same head.
     * A partial record is never repaired or truncated automatically.
     */
    public function append(string $checkpoint, ?array $acknowledgedHead, bool $pending = false): array
    {
        if ($checkpoint === '' || strlen($checkpoint) > 32 * 1024 * 1024) throw new RuntimeException('Invalid journal checkpoint.');
        return $this->locked(true, function ($fp) use ($checkpoint, $acknowledgedHead, $pending) {
            [$head, $previous, $existing, $wasPending] = $this->scan($fp);
            if ($head !== $acknowledgedHead) {
                if ($head !== null && $previous === $acknowledgedHead && $existing === $checkpoint && $wasPending === $pending) {
                    if (!fsync($fp)) throw new RuntimeException('Journal durability failed.');
                    return $head;
                }
                throw new RuntimeException('Journal head mismatch. Restore remains quarantined.');
            }
            if ($head !== null && $existing === $checkpoint && $wasPending === $pending) return $head;
            if ($pending !== ($head !== null && !$wasPending)) {
                throw new RuntimeException('Journal intent required. Restore remains quarantined.');
            }
            $sequence = ($head['sequence'] ?? 0) + 1;
            $plain = json_encode(['scope'=>$this->scope,'sequence'=>$sequence,'previous'=>$head['digest'] ?? null,
                'pending'=>$pending, 'checkpoint'=>$checkpoint], JSON_THROW_ON_ERROR);
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $raw = $nonce.sodium_crypto_secretbox($plain, $nonce, $this->key);
            $line = base64_encode($raw)."\n";
            if (strlen($line) >= self::MAX_RECORD || fstat($fp)['size'] + strlen($line) > self::MAX_JOURNAL) {
                throw new RuntimeException('Journal capacity exceeded.');
            }
            if (fseek($fp, 0, SEEK_END) !== 0 || fwrite($fp, $line) !== strlen($line) || !fflush($fp) || !fsync($fp)) {
                throw new RuntimeException('Journal append failed. Restore remains quarantined.');
            }
            return ['sequence'=>$sequence,'digest'=>hash('sha256', $raw)];
        });
    }

    public function pendingCheckpoint(array $independentHead): string
    {
        return $this->locked(false,function ($fp) use ($independentHead) {
            [$head, , $checkpoint, $pending]=$this->scan($fp);
            if ($head===null || $head!==$independentHead || !$pending) {
                throw new RuntimeException('No matching pending erasure intent. Restore remains quarantined.');
            }
            return $checkpoint;
        });
    }

    /** A restored baseline must belong to this authenticated chain, not merely
     * match the digest of an unrelated database supplied by the caller. */
    public function currentForRestore(array $independentHead,string $restoredCheckpoint): string
    {
        if (!preg_match('/\A[a-f0-9]{64}\z/',$restoredCheckpoint)) {
            throw new RuntimeException('Invalid restored checkpoint pin.');
        }
        return $this->locked(false,function ($fp) use ($independentHead,$restoredCheckpoint) {
            [$head, , $checkpoint, $pending, $matched]=$this->scan($fp,$restoredCheckpoint);
            if ($head===null || $head!==$independentHead) {
                throw new RuntimeException('Journal head mismatch. Restore remains quarantined.');
            }
            if ($pending) throw new RuntimeException('Unfinished erasure intent. Restore remains quarantined.');
            if (!$matched || hash_equals($restoredCheckpoint,hash('sha256',$checkpoint))) {
                throw new RuntimeException('Restored checkpoint is not an earlier sealed journal record. Restore remains quarantined.');
            }
            return $checkpoint;
        });
    }

    public function current(array $independentHead): string
    {
        return $this->locked(false, function ($fp) use ($independentHead) {
            [$head, , $checkpoint, $pending] = $this->scan($fp);
            if ($head === null || $head !== $independentHead) {
                throw new RuntimeException('Journal head mismatch. Restore remains quarantined.');
            }
            if ($pending) throw new RuntimeException('Unfinished erasure intent. Restore remains quarantined.');
            return $checkpoint;
        });
    }
}
