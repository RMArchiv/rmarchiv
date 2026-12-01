<?php

namespace App\Services;

use FilesystemIterator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Single-host private staging contract. Each job reserves its entire bounded
 * payload and possible second assembly copy; no client-supplied path.
 */
final class LegacyUploadCapacity
{
    private const OWNER_JOBS = 16;
    private const TOTAL_JOBS = 256;

    public function locked(callable $callback): mixed
    {
        $root = rtrim(Storage::disk('legacy_uploads')->path(''), DIRECTORY_SEPARATOR);
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
            throw new RuntimeException('Cannot initialize legacy upload storage.');
        }
        abort_unless(realpath($root) === $root, 503);
        $lockPath = $root.'/.legacy-upload.lock';
        abort_if(is_link($lockPath) || (file_exists($lockPath) && !is_file($lockPath)), 503);
        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            throw new RuntimeException('Cannot lock legacy upload storage.');
        }
        try {
            abort_unless(flock($lock, LOCK_EX), 503);
            return $callback();
        } finally {
            fclose($lock);
        }
    }

    /** Called under the global lock for every new job. Existing jobs may resume. */
    public function reserve(int $owner, string $id): void
    {
        abort_unless($owner > 0 && Str::isUuid($id), 422);
        $root = rtrim(Storage::disk('legacy_uploads')->path(''), DIRECTORY_SEPARATOR);
        $users = $root.'/users';
        if (!file_exists($users) && !is_link($users)) {
            return;
        }
        $this->directory($users);
        $own = 0;
        $total = 0;
        $found = false;
        $owners = 0;
        foreach (new FilesystemIterator($users, FilesystemIterator::SKIP_DOTS) as $user) {
            abort_if(++$owners > 512, 503, 'Legacy upload storage requires review.');
            $name = $user->getFilename();
            abort_unless(preg_match('/\A[1-9][0-9]*\z/', $name), 503, 'Legacy upload storage requires review.');
            $this->directory($user->getPathname());
            foreach (new FilesystemIterator($user->getPathname(), FilesystemIterator::SKIP_DOTS) as $job) {
                $uuid = $job->getFilename();
                abort_unless(Str::isUuid($uuid), 503, 'Legacy upload storage requires review.');
                $this->directory($job->getPathname());
                $total++;
                if ($name === (string) $owner) {
                    $own++;
                    if ($uuid === $id) {
                        $found = true;
                        $this->inspectJob($job->getPathname());
                    }
                }
                // Refuse abnormal inventories instead of walking unbounded trees.
                abort_if($total > self::TOTAL_JOBS, 503, 'Legacy upload storage requires review.');
            }
        }
        if (!$found) {
            abort_if($own >= self::OWNER_JOBS, 429, 'Pending legacy upload limit reached.');
            abort_if($total >= self::TOTAL_JOBS, 503, 'Legacy upload storage capacity reached.');
        }
    }

    public function directory(string $path): void
    {
        abort_unless(!is_link($path) && is_dir($path) && realpath($path) === $path,
            503, 'Legacy upload storage requires review.');
    }

    /** Inspect only the bounded server-generated layout of the selected job. */
    public function inspectJob(string $path): void
    {
        $this->directory($path);
        $bytes = 0;
        $rootEntries = 0;
        foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $entry) {
            abort_if(++$rootEntries > 7, 503, 'Legacy upload storage requires review.');
            $name = $entry->getFilename();
            if (in_array($name, ['parts','hashes'], true)) {
                $this->directory($entry->getPathname());
                $count = 0;
                foreach (new FilesystemIterator($entry->getPathname(), FilesystemIterator::SKIP_DOTS) as $part) {
                    abort_unless(++$count <= 128 && preg_match('/\\A(?:0|[1-9][0-9]{0,2})\\z/', $part->getFilename())
                        && (int) $part->getFilename() < 128, 503, 'Legacy upload storage requires review.');
                    $bytes += $this->size($part->getPathname(), $name === 'hashes' ? 64 : 20 * 1024 * 1024);
                }
                continue;
            }
            $limit = match ($name) {
                'payload', 'assembling' => 20 * 1024 * 1024,
                'thumbnail.png' => 1024 * 1024,
                'metadata.json', 'chunks.json' => 4096,
                default => 0,
            };
            abort_unless($limit > 0, 503, 'Legacy upload storage requires review.');
            $bytes += $this->size($entry->getPathname(), $limit);
        }
        // A crash can leave a second copy during assembly. Bound the total
        // and refuse suspicious files rather than remove them automatically.
        abort_if($bytes > 42 * 1024 * 1024, 503, 'Legacy upload storage requires review.');
    }

    private function size(string $path, int $limit): int
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        abort_unless(is_array($stat) && ($stat['mode'] & 0170000) === 0100000
            && $stat['nlink'] === 1 && realpath($path) === $path
            && $stat['size'] <= $limit, 503, 'Legacy upload storage requires review.');
        return $stat['size'];
    }

    public function readableFile(string $path, int $limit): bool
    {
        clearstatcache(true, $path);
        $stat = @lstat($path);
        return is_array($stat) && ($stat['mode'] & 0170000) === 0100000
            && $stat['nlink'] === 1 && realpath($path) === $path
            && $stat['size'] <= $limit;
    }

    /** Remove empty owner directories only; never recursively clean unknown jobs. */
    public function pruneOwner(int $owner): void
    {
        $path = Storage::disk('legacy_uploads')->path('users/'.$owner);
        if (is_dir($path) && !is_link($path) && realpath($path) === $path) {
            @rmdir($path);
        }
    }
}
