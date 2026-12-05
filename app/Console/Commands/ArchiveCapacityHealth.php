<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\ArchiveCapacityProbe;
use Illuminate\Console\Command;

final class ArchiveCapacityHealth extends Command
{
    protected $signature = 'archive:capacity-health';
    protected $description = 'Read-only capacity check of verified DB, application storage and archive filesystems';

    public function handle(ArchiveCapacityProbe $probe): int
    {
        $dbWarn = $this->integer('health_db_warn_mib', 1, 1048576);
        $dbCritical = $this->integer('health_db_critical_mib', 1, 1048576);
        $storageWarn = $this->integer('health_storage_warn_mib', 1, 1048576);
        $storageCritical = $this->integer('health_storage_critical_mib', 1, 1048576);
        $warnPercent = $this->integer('health_warn_percent', 1, 100);
        $criticalPercent = $this->integer('health_critical_percent', 1, 100);
        if (in_array(null, [$dbWarn,$dbCritical,$storageWarn,$storageCritical,$warnPercent,$criticalPercent], true)
            || $dbCritical >= $dbWarn || $storageCritical >= $storageWarn || $criticalPercent >= $warnPercent) {
            $this->line('{"state":"unknown","reason":"invalid_thresholds","exit_code":3}');
            return 3;
        }
        $results = [];
        $exit = 0;
        foreach (['database', 'storage', 'archive'] as $name) {
            $warn = ($name === 'database' ? $dbWarn : $storageWarn) * 1048576;
            $critical = ($name === 'database' ? $dbCritical : $storageCritical) * 1048576;
            try {
                $measurement = $probe->{$name}();
            } catch (\Throwable $e) {
                // Never print connection parameters, server paths or exceptions.
                $measurement = null;
            }
            $free = $measurement['free_bytes'] ?? null;
            $total = $measurement['total_bytes'] ?? null;
            if (!is_int($free) || !is_int($total) || $free < 0 || $total <= 0 || $free > $total) {
                $results[$name] = ['state' => 'unknown'];
                $exit = max($exit, 3);
                continue;
            }
            $percent = 100.0 * ($free / $total);
            $level = ($free <= $critical || $percent <= $criticalPercent) ? 2
                : (($free <= $warn || $percent <= $warnPercent) ? 1 : 0);
            $results[$name] = [
                'state' => ['ok','warning','critical'][$level],
                'free_bytes' => $free, 'total_bytes' => $total, 'free_percent' => round($percent, 2),
                'warn_bytes' => $warn, 'critical_bytes' => $critical,
                'warn_percent' => $warnPercent, 'critical_percent' => $criticalPercent,
            ];
            $exit = max($exit, $level);
        }
        $this->line(json_encode([
            'state' => ['ok','warning','critical','unknown'][$exit],
            'exit_code' => $exit, 'measurements' => $results,
        ], JSON_THROW_ON_ERROR));
        return $exit;
    }

    private function integer(string $key, int $min, int $max): ?int
    {
        $value = config('preservation.'.$key);
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A[1-9][0-9]{0,8}\z/', (string) $value)) return null;
        $value = (int) $value;
        return $value >= $min && $value <= $max ? $value : null;
    }
}
