<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Shared single-host and database fence for manual and recurring sweeps. */
final class ArchiveFixitySweepLock
{
    public function run(callable $work): mixed
    {
        $db = DB::connection();
        $lock = 'rmarchiv.fixity.'.substr(hash('sha256', $db->getDatabaseName()), 0, 40);
        $handle = fopen(storage_path('app/.fixity-backfill.lock'), 'c');
        if (!$handle) throw new RuntimeException('Fixity lock unavailable.');
        if (!flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            throw new FixitySweepBusy();
        }
        try {
            $pdo = $db->getPdo();
            if ((int) ($db->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock], false)->acquired ?? 0) !== 1) {
                throw new FixitySweepBusy();
            }
            $assertOwned = static function () use ($db, $pdo, $lock): void {
                if ($db->getPdo() !== $pdo
                    || (int) ($db->selectOne('SELECT IS_USED_LOCK(?) = CONNECTION_ID() AS owned', [$lock], false)->owned ?? 0) !== 1
                    || $db->getPdo() !== $pdo) {
                    throw new RuntimeException('Fixity sweep lock lost.');
                }
            };
            try {
                $assertOwned();
                return $work($assertOwned);
            } finally {
                try {
                    $stmt = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                    $stmt->execute([$lock]);
                } catch (\PDOException $e) {
                    // A disconnected session has already lost its advisory lock.
                }
            }
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
