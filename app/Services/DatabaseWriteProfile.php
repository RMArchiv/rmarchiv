<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Database\Connection;
use RuntimeException;

/** Fixed, aggregate-only MariaDB write-path diagnostics. No DDL, DML or server changes. */
final class DatabaseWriteProfile
{
    private const COUNTERS = [
        'UPTIME', 'INNODB_DATA_FSYNCS', 'INNODB_OS_LOG_FSYNCS', 'INNODB_LOG_WRITES',
        'INNODB_LOG_WAITS', 'INNODB_ROW_LOCK_WAITS', 'INNODB_ROW_LOCK_TIME',
        'INNODB_BUFFER_POOL_WAIT_FREE', 'COM_COMMIT', 'COM_ROLLBACK',
    ];

    public function capture(Connection $db): array
    {
        if ($db->getDriverName() !== 'mysql' || $db->transactionLevel() !== 0) {
            throw new RuntimeException('Unexpected database context.');
        }

        $settings = $db->selectOne('SELECT @@GLOBAL.innodb_flush_log_at_trx_commit AS redo_flush, @@GLOBAL.sync_binlog AS sync_binlog, @@GLOBAL.log_bin AS log_bin', [], false);
        if (!$settings || !in_array((string) $settings->redo_flush, ['0','1','2','3'], true)
            || !ctype_digit((string) $settings->sync_binlog)
            || !in_array((string) $settings->log_bin, ['0','1'], true)) {
            throw new RuntimeException('Unexpected durability metadata.');
        }

        $counters = array_fill_keys(self::COUNTERS, null);
        $placeholders = implode(',', array_fill(0, count(self::COUNTERS), '?'));
        foreach ($db->select('SELECT VARIABLE_NAME AS name, VARIABLE_VALUE AS value FROM information_schema.GLOBAL_STATUS WHERE VARIABLE_NAME IN ('.$placeholders.')', self::COUNTERS, false) as $row) {
            $name = strtoupper((string) $row->name);
            if (!array_key_exists($name, $counters) || !ctype_digit((string) $row->value)) {
                throw new RuntimeException('Unexpected counter metadata.');
            }
            // Keep decimal strings to avoid truncating very large counters.
            $counters[$name] = (string) $row->value;
        }

        $tables = [];
        foreach (['games','sessions'] as $table) {
            $meta = $db->selectOne('SELECT ENGINE AS engine, DATA_LENGTH AS data_bytes, INDEX_LENGTH AS index_bytes, TABLE_ROWS AS estimated_rows FROM information_schema.TABLES WHERE TABLE_SCHEMA=? AND TABLE_NAME=? AND TABLE_TYPE=?', [$db->getDatabaseName(), $table, 'BASE TABLE'], false);
            if (!$meta || $meta->engine !== 'InnoDB') {
                throw new RuntimeException('Unexpected table engine.');
            }
            $indexes = $db->select('SELECT SEQ_IN_INDEX AS sequence_no, COLUMN_NAME AS column_name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? AND TABLE_NAME=? ORDER BY INDEX_NAME,SEQ_IN_INDEX', [$db->getDatabaseName(), $table], false);
            $leading = [];
            foreach ($indexes as $index) {
                if ((int) $index->sequence_no === 1) {
                    $leading[] = (string) $index->column_name;
                }
            }
            $tables[$table] = [
                'engine' => 'InnoDB',
                'estimated_rows' => (int) $meta->estimated_rows,
                'data_bytes' => (int) $meta->data_bytes,
                'index_bytes' => (int) $meta->index_bytes,
                'id_indexed' => in_array('id', $leading, true),
                'last_activity_indexed' => in_array('last_activity', $leading, true),
                'user_id_indexed' => in_array('user_id', $leading, true),
            ];
        }

        return [
            'observed_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'scope' => 'server-wide counters, current schema table metadata',
            'durability' => [
                'innodb_flush_log_at_trx_commit' => (int) $settings->redo_flush,
                'sync_binlog' => (int) $settings->sync_binlog,
                'log_bin' => (bool) $settings->log_bin,
            ],
            'counters' => $counters,
            'tables' => $tables,
        ];
    }
}
