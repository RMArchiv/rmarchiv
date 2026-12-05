<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Read only. The DB filesystem is NOT inferred from the web container.
 * A dedicated empty directory on the database volume must be mounted read-only
 * by an operator who verified the device against the actual database datadir.
 */
class ArchiveCapacityProbe
{
    public const DB_MOUNT = '/run/rmarchiv-db-space';

    public static function readOnlyMount(string $mountInfo): bool
    {
        $matches = [];
        foreach (explode("\n", $mountInfo) as $line) {
            $parts = explode(' ', $line);
            if (($parts[4] ?? null) === self::DB_MOUNT) {
                $matches[] = explode(',', $parts[5] ?? '');
            }
        }
        return count($matches) === 1 && in_array('ro', $matches[0], true)
            && !in_array('rw', $matches[0], true);
    }

    /** @return array{free_bytes:int,total_bytes:int}|null */
    public function database(): ?array
    {
        $host = config('preservation.health_db_hostname');
        $datadir = config('preservation.health_db_datadir');
        $device = config('preservation.health_db_device');
        if (PHP_OS_FAMILY !== 'Linux' || config('database.default') !== 'mysql'
            || !is_string($host) || $host === ''
            || !is_string($datadir) || !str_starts_with($datadir, '/')
            || (!is_string($device) && !is_int($device)) || !ctype_digit((string) $device)) {
            return null;
        }
        $info = @file_get_contents('/proc/self/mountinfo');
        if (!is_string($info) || !self::readOnlyMount($info)
            || realpath(self::DB_MOUNT) !== self::DB_MOUNT || !is_dir(self::DB_MOUNT)) {
            return null;
        }
        $stat = @stat(self::DB_MOUNT);
        if (!is_array($stat) || (string) $stat['dev'] !== (string) $device) return null;
        $server = DB::selectOne('SELECT @@hostname AS host, @@datadir AS datadir', [], false);
        if (!$server || $server->host !== $host || rtrim((string) $server->datadir, '/') !== rtrim($datadir, '/')) {
            return null;
        }
        return $this->measure(self::DB_MOUNT);
    }

    public function storage(): ?array
    {
        return $this->measure(storage_path('app'));
    }

    public function archive(): ?array
    {
        return $this->measure(Storage::disk('local')->path('games'));
    }

    private function measure(string $path): ?array
    {
        $canonical = realpath($path);
        if ($canonical === false || !is_dir($canonical)) return null;
        $free = @disk_free_space($canonical);
        $total = @disk_total_space($canonical);
        if ($free === false || $total === false || !is_finite($free) || !is_finite($total)
            || $free < 0 || $total <= 0 || $free > $total || $total >= PHP_INT_MAX) {
            return null;
        }
        return ['free_bytes' => (int) $free, 'total_bytes' => (int) $total];
    }
}
