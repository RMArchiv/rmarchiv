<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\DevRestoreRehearsalTarget;
use RuntimeException;

/**
 * Local authenticated encryption for new offline rehearsal artifacts.
 * No external key custody or retention claim is made by this service.
 */
final class PrivacyBackupEnvelope
{
    private const MAGIC = "RMARCHIV-PRIVACY-BACKUP-1\n";
    private const CHUNK = 1048576;

    public function seal(string $plain, string $keyDirectory, string $digest, int $bytes): array
    {
        $this->validate($plain, $keyDirectory, $digest, $bytes);
        $key = $this->key($keyDirectory, true);
        $input = $this->openPrivate($plain);
        $output = null;
        try {
            [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
            $output = $this->exclusive($plain.'.sealed');
            $this->write($output, self::MAGIC.$header);
            $hash = hash_init('sha256');
            $count = 0;
            while (!feof($input)) {
                $chunk = fread($input, self::CHUNK);
                if ($chunk === false || ($chunk === '' && !feof($input))) {
                    throw new RuntimeException('Cannot read backup artifact.');
                }
                if ($chunk === '') break;
                $count += strlen($chunk);
                if ($count > $bytes) throw new RuntimeException('Backup length changed.');
                hash_update($hash, $chunk);
                $this->push($output, $state, $chunk, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
            }
            if ($count !== $bytes || !hash_equals($digest, hash_final($hash))) {
                throw new RuntimeException('Plaintext backup pin mismatch.');
            }
            $this->push($output, $state, '', SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);
            if (!fflush($output) || !fsync($output)) {
                throw new RuntimeException('Encrypted backup durability failed.');
            }
        } finally {
            fclose($input);
            if (is_resource($output)) fclose($output);
            sodium_memzero($key);
        }
        // Never delete the source on the strength of the write operation alone.
        return $this->verify($plain, $keyDirectory, $digest, $bytes);
    }

    /** Authenticate all frames, terminal marker, and the independently pinned plaintext. */
    public function verify(string $plain, string $keyDirectory, string $digest, int $bytes, ?string $restoreDirectory = null): array
    {
        $this->validate($plain, $keyDirectory, $digest, $bytes);
        if ($restoreDirectory !== null) {
            $restoreDirectory = DevRestoreRehearsalTarget::privateDirectory($restoreDirectory);
            foreach ([dirname($plain), $keyDirectory] as $privateDirectory) {
                if ($restoreDirectory === $privateDirectory || str_starts_with($restoreDirectory, $privateDirectory.'/')
                    || str_starts_with($privateDirectory, $restoreDirectory.'/')) {
                    throw new RuntimeException('Restore output must be independently quarantined.');
                }
            }
        }
        $key = $this->key($keyDirectory, false);
        $input = $this->openPrivate($plain.'.sealed');
        $output = null;
        try {
            if ($restoreDirectory !== null) $output = $this->exclusive($restoreDirectory.'/'.basename($plain));
            $encryptedHash = hash_init('sha256');
            $magic = $this->read($input, strlen(self::MAGIC));
            $header = $this->read($input, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
            if ($magic !== self::MAGIC) throw new RuntimeException('Invalid backup envelope.');
            hash_update($encryptedHash, $magic.$header);
            $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
            $hash = hash_init('sha256');
            $count = 0;
            while (true) {
                $lengthBytes = $this->read($input, 4);
                $length = unpack('Nlength', $lengthBytes)['length'];
                if ($length < SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES
                    || $length > self::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES) {
                    throw new RuntimeException('Invalid encrypted backup frame.');
                }
                $cipher = $this->read($input, $length);
                hash_update($encryptedHash, $lengthBytes.$cipher);
                $decoded = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $cipher, self::MAGIC);
                if ($decoded === false) throw new RuntimeException('Backup authentication failed.');
                [$chunk, $tag] = $decoded;
                if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) {
                    if ($chunk !== '' || fread($input, 1) !== '' || !feof($input)) {
                        throw new RuntimeException('Invalid encrypted backup termination.');
                    }
                    break;
                }
                if ($tag !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE || $chunk === '') {
                    throw new RuntimeException('Invalid encrypted backup tag.');
                }
                $count += strlen($chunk);
                if ($count > $bytes) throw new RuntimeException('Backup length mismatch.');
                hash_update($hash, $chunk);
                if (is_resource($output)) $this->write($output, $chunk);
            }
            if ($count !== $bytes || !hash_equals($digest, hash_final($hash))) {
                throw new RuntimeException('Backup plaintext pin mismatch.');
            }
            if (is_resource($output) && (!fflush($output) || !fsync($output))) {
                throw new RuntimeException('Restored artifact durability failed.');
            }
            return [
                'plaintext_bytes' => $count, 'plaintext_sha256' => $digest,
                'encrypted_sha256' => hash_final($encryptedHash),
                'authenticated' => true, 'promotion_authorized' => false,
            ];
        } finally {
            fclose($input);
            if (is_resource($output)) fclose($output);
            sodium_memzero($key);
        }
    }

    private function validate(string $plain, string $keyDirectory, string $digest, int $bytes): void
    {
        $directory = DevRestoreRehearsalTarget::privateDirectory(dirname($plain));
        $keyDirectory = DevRestoreRehearsalTarget::privateDirectory($keyDirectory);
        if (!in_array(basename($plain), ['cold.tar', 'backup.sql'], true)
            || $plain !== $directory.'/'.basename($plain)
            || $directory === $keyDirectory || str_starts_with($directory, $keyDirectory.'/')
            || str_starts_with($keyDirectory, $directory.'/')
            || $bytes < 1 || !preg_match('/\A[a-f0-9]{64}\z/', $digest)) {
            throw new RuntimeException('Invalid private backup artifact or independent pin.');
        }
    }

    private function key(string $directory, bool $create): string
    {
        $path = $directory.'/backup.key';
        if ($create && !file_exists($path) && !is_link($path)) {
            $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
            $fp = $this->exclusive($path);
            try {
                $this->write($fp, $key);
                if (!fflush($fp) || !fsync($fp)) throw new RuntimeException('Backup key durability failed.');
            } finally { fclose($fp); sodium_memzero($key); }
        }
        $fp = $this->openPrivate($path);
        try {
            $key = $this->read($fp, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES);
            if (fread($fp, 1) !== '' || !feof($fp)) throw new RuntimeException('Invalid backup key length.');
            return $key;
        } finally { fclose($fp); }
    }

    private function openPrivate(string $path)
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        if (!$stat || ($stat['mode'] & 0170000) !== 0100000
            || ($stat['mode'] & 0777) !== 0600 || $stat['nlink'] !== 1
            || $stat['uid'] !== posix_geteuid() || realpath($path) !== $path) {
            throw new RuntimeException('Private regular file required.');
        }
        $fp = @fopen($path, 'rb');
        if (!$fp) throw new RuntimeException('Private file unavailable.');
        $opened = fstat($fp);
        foreach (['dev', 'ino', 'mode', 'uid', 'nlink', 'size'] as $field) {
            if (!$opened || $opened[$field] !== $stat[$field]) {
                fclose($fp);
                throw new RuntimeException('Private file changed.');
            }
        }
        return $fp;
    }

    private function exclusive(string $path)
    {
        $old = umask(0077);
        try { $fp = @fopen($path, 'xb'); } finally { umask($old); }
        if (!$fp) throw new RuntimeException('Artifact already exists or is unavailable.');
        return $fp;
    }

    private function write($fp, string $data): void
    {
        $offset = 0;
        while ($offset < strlen($data)) {
            $written = fwrite($fp, substr($data, $offset));
            if (!$written) throw new RuntimeException('Backup write failed.');
            $offset += $written;
        }
    }

    private function read($fp, int $length): string
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($fp, $length - strlen($data));
            if ($chunk === false || $chunk === '') throw new RuntimeException('Truncated backup envelope.');
            $data .= $chunk;
        }
        return $data;
    }

    private function push($fp, string &$state, string $chunk, int $tag): void
    {
        $cipher = sodium_crypto_secretstream_xchacha20poly1305_push($state, $chunk, self::MAGIC, $tag);
        $this->write($fp, pack('N', strlen($cipher)).$cipher);
    }
}
