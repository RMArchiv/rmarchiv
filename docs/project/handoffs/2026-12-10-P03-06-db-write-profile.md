# #804 — DEV database write-path evidence

10.12.2026, base 2fd4a243. Prior CI 48657399298: at last observation 3 jobs successful, verify in isolated HTTPS browser regression still running. No failed step observed; do not mark CI green until complete. #806/#805/#803 closed, Laravel 13.46.0 live DEV. #804 and #409 open.

## Diagnostic implementation
New Artisan performance:db-write-profile, explicit DEV IP and server hostname pins, branch/APP_URL/non-production/debug-off guards and fixed mysql writer connection identity. No env override, no arbitrary SQL, no credentials or row payloads emitted, no mutations/config changes. Six fixed SELECT queries in DatabaseWriteProfile report only whitelisted MariaDB durability variables, server-wide cumulative numeric counters (decimal strings, unavailable counters null), and current schema aggregate games/sessions metadata and leading-column index presence. Does not read rows from games or sessions. Not enabled on a schedule or web endpoint. No new dependency or migration.

Isolated test network internal, only rmarchiv-local-test-db. First new test attempt passed the body but test fixture teardown invoked forward-only backup-restore migration rollback and errored; switched new test setup to the existing isolated migrate:fresh pattern, never weakened migration or assertions. Final DatabaseWriteProfileTest|HttpReadSemanticsTest|DevProxySessionTest 8/108 PASS. Assertions include six SELECTs, no direct row-table reads, allowed output shape, InnoDB/index flags, open-transaction refusal and test-context command refusal. PHP lint 4/4. Actual DEV wrong hostname refusal at identity; two successful aggregate receipts.

## Actual DEV receipts (UTC)
Source independently checked rmarchiv_db_dev network/address/hostname. DB host bind /home/docker/rmarchiv/dev/db on ext4 /dev/md3, sysfs rotational=1 and md level raid6. This is host metadata, not a physical disk benchmark.

| Metric | 22:15:48 | 22:16:30 |
|---|---:|---:|
| innodb_flush_log_at_trx_commit | 1 | 1 |
| log_bin | false | false |
| sync_binlog | 0 | 0 |
| INNODB_DATA_FSYNCS | 13188 | 13190 |
| INNODB_LOG_WRITES | 12647 | 12649 |
| INNODB_LOG_WAITS | 0 | 0 |
| INNODB_ROW_LOCK_WAITS | 133 | 133 |
| INNODB_ROW_LOCK_TIME | 1 | 1 |
| INNODB_BUFFER_POOL_WAIT_FREE | 0 | 0 |
| sessions estimated rows | 72 | 73 |
| sessions data bytes | 65536 | 65536 |

INNODB_OS_LOG_FSYNCS unavailable; no invented value. Counters are server-wide cumulative, not attributable to a request. One normal fixed HEAD /games/2759 between snapshots HTTP 200, 23 queries, session-write 7.56 ms, related-games 19.92 ms, SQL 41.14 ms, kernel 124.12 ms. HEAD no game view UPDATE; normal session persistence remains. No content/QA data writes, but ordinary session metadata changes. Both tables InnoDB; games id indexed and ~3910 estimated rows. sessions unique ID index, no leading last_activity/user_id index; currently small, no evidence an extra index improves synchronous per-request writes. No change to session GC, logout/revocation, view accounting or transaction durability.

Strict commit flushing on rotational RAID6 is a plausible contributor to variable autocommit write latency, not a proven causal attribution; no log waits or additional row-lock waits observed in 42s sample. Do not reduce commit flush or change session driver, background view counting, database storage, or proxy without independent design/owner decision. A dedicated SSD/NVMe DB volume is an operational option to evaluate with controlled isolated durable-write benchmarks and operator-approved migration/rollback, not a requirement or executed change. Remaining #804 representative performance gate open; further safe code work can continue independently under ADR-0007 without claiming latency goal achieved. No production changes.
