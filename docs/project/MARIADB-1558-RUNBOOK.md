# DEV-only MariaDB system-table maintenance (#615)

**Status: DEV maintenance performed on 2026-12-06 with Marcel's explicit approval; remote acceptance pending.** For any future maintenance, require a new explicit approval and backup receipt. No production action, no automatic deployment, no change to #415. A green synthetic rehearsal is not a real backup receipt. Use an operator terminal, not the web application or an AI shell-policy workaround.

## 1. Identify and quiesce

Record UTC time, approved ticket/window, exact DEV compose project, DB container ID, image ID/digest, server/client versions, database name, all mounted data/config/key/plugin paths, ownership and available disk capacity. Independently confirm that every writer (web, queue, scheduler, external DB clients and imports) targets DEV and can be stopped. Do not copy production credentials. Inventory current application table counts, schema and triggers, users/grants, engines and replication/encryption configuration without logging secrets. Confirm all data paths, including external tablespaces/keys if present. Unknown mount, server version, encryption or replication state: STOP. Have a separate protected backup destination outside the repository and sufficient space for original + cold copy + repaired clone + logical restore.

Use a protected client option file **inside the verified DEV DB container**, mode 0600, socket protocol, privileged backup/upgrade access. Never put passwords in arguments, environment dumps, logs or Git. In the following examples operator variables DEV_DB, APP_DB, CLIENT_CNF, IMAGE and BACKUP are explicit, independently verified values; do not copy them from another deployment. Use a new private backup directory, umask 077; do not overwrite existing backups. Keep shell redirections on the operator host, not in MCP. Do not set MARIADB_AUTO_UPGRADE on the source.

## 2. Logical pre-dump and cold backup

With writers quiesced, DB still running, try a complete application dump:
```bash
docker exec "$DEV_DB" mariadb-dump --defaults-extra-file="$CLIENT_CNF" --protocol=socket --single-transaction --routines --events --triggers --hex-blob --databases "$APP_DB" > "$BACKUP/pre-full.sql"
```
Check exit status before accepting any file. ERROR 1558 makes this an incomplete dump even if many bytes were written. Keep the failed artifact separately labelled, not a restore candidate. Record the error class only. If routine/event enumeration fails, produce an explicitly partial application-data dump:
```bash
docker exec "$DEV_DB" mariadb-dump --defaults-extra-file="$CLIENT_CNF" --protocol=socket --single-transaction --skip-routines --skip-events --triggers --hex-blob --databases "$APP_DB" > "$BACKUP/pre-data-only.sql"
```
Confirm exit zero, nonempty dump and checksum; never equate this with complete backup. Nontransactional tables require verified write quiescence. Stop only the verified DEV DB cleanly; confirm stopped, no other process uses the datadir. Preserve a cold physical snapshot of **every** required mount, including mysql system tables, using the host's supported snapshot/backup mechanism. For a confirmed single Docker volume DATAVOL, with no external data, a read-only mount example is:
```bash
docker run --rm --network none --entrypoint tar --mount "type=volume,source=$DATAVOL,target=/snapshot,readonly" "$IMAGE" -C /snapshot -cpf - . > "$BACKUP/pre-cold.tar"
sha256sum "$BACKUP/pre-cold.tar" > "$BACKUP/pre-cold.tar.sha256"
sha256sum -c "$BACKUP/pre-cold.tar.sha256"
```
For bind mounts use the verified exact source and preserve numeric ownership, modes, links, ACLs/xattrs and external dependencies as applicable; do not assume the example suffices. Store backups encrypted/access-restricted according to operator policy, independently retain the checksum and inventory. If any step fails, do not upgrade. Restore original service only under the operator's recovery decision.

## 3. Prove restore and repair on an isolated clone

Create a new, empty, uniquely named volume with no other attachments. Verify SHA-256 before extraction; do not extract untrusted archives. Restore the cold snapshot preserving ownership and attributes; compare file manifests (paths, types, permissions, owners, sizes, hashes). Use the exact currently installed image digest and compatible configuration, no ports, network none, event scheduler off, socket-only. Do not mount original datadir or shared live storage writable. Verify that the clone reproduces the original ERROR 1558 and application-data inventory. On the clone only, run the vendor utility:
```bash
docker exec "$CLONE_DB" mariadb-upgrade --defaults-extra-file="$CLONE_CNF" --protocol=socket --force
```
Check exit and every upgrade phase; verify routine and event metadata, triggers, grants, table checks, known application queries and expected data/row counts. Stop/restart clone with same pinned image; repeat. Produce a complete routine/event/trigger-inclusive application dump from repaired clone, checksum and restore it into a second empty isolated compatible instance. Compare schema/data/object inventory, routine definitions/behavior where safe, trigger/event definitions (scheduler OFF), views and application smoke on isolated test configuration. Never execute unknown routines/events on live data. Preserve pre-upgrade and recovered backup receipts separately. Verify a separate cold rollback clone can be opened with the **original current** image; it may still have 1558, which is the original baseline. The healthy 11.2.2 logical rollback is a separate synthetic proof, not a claim that the current datadir can be downgraded.

## 4. Actual maintenance (only after separate explicit approval)

Stop gate: operator signs the target identity, write quiescence, checksummed cold snapshot, isolated restore and repair, full recovered dump/restore, inventory comparison and rollback plan. If any evidence is missing, keep the maintenance blocked. Only with explicit Marcel approval and a current unchanged backup receipt, restart the verified DEV DB socket-only or otherwise keep writers isolated; run the same vendor upgrade command against DEV (not clone) with verified options. No manual mysql.proc DDL. Stop on nonzero exit, warnings affecting correctness, object/count discrepancy, broken grants or failed checks. Restart the pinned DEV image and repeat inventory and full logical dump/restore validation. Start DEV app/queue/scheduler only after checks pass; read-only HTTP smoke /login, /games and /stats, plus operator-approved synthetic routine check. Record results, cleanup isolated clones only after verifying their identities, retain backup per policy. Never switch production or enable pending flags.

## 5. Rollback

Keep application writers stopped. Preserve failed upgraded datadir separately (no destructive overwrite). Restore the verified pre-maintenance cold snapshot into a new volume/path; pin original current image/config, verify isolation, identity, manifest and baseline including ERROR 1558 if it was present. Only then operator switches the verified DEV mount back and verifies application service. If baseline cannot be restored, remain stopped and escalate. Do not start old binaries on upgraded datadir, import partial SQL over existing data, discard the only copy, or treat a repaired clone as a proven backup of the live instance without matching receipts. If writes resumed, rollback requires a new reconciliation decision; do not silently discard writes.

## Rehearsal

`python3 scripts/ci-mariadb-1558.py` creates only UUID-named disposable networkless containers/volumes with original synthetic data. It checks healthy 11.2.2 dump, reproduces 1558 on 13.0.2, produces partial dump, verifies cold copy manifest, repairs clone, restarts, restores full recovered dump and confirms source remained at broken baseline; healthy pre-upgrade logical rollback remains separate. No live DB parameters are accepted. CI job mariadb-upgrade. Actual DEV maintenance evidence is recorded below. This approval does not authorize historical fixture transfer.

## DEV execution and evidence (2026-12-06)

- Target: original DEV MariaDB 13.0.2 container, verified image SHA-256 `c912705a92a6b0645980ede642c047dbf24197c0a0cde1af8668aa51b68e4e31`, single DEV datadir bind; application schema contains 89 tables, including three MyISAM tables. No external InnoDB tablespace paths, active encryption plugins or datadir symlinks found; binlog, wsrep and event scheduler OFF. No other DB sessions observed before quiescing.
- Full direct pre-upgrade dump failed at routine metadata with ERROR 1558 (21 vs 22 columns). Its 334057924 bytes are explicitly labelled incomplete, **not** a restore candidate. DEV web/nginx stopped, read_only ON, consistent data-only dump under global read lock, clean DB shutdown exit 0.
- Private local backup directory outside repository, mode 0700, files mode 0600. The SQL files, physical datadir and per-table checksum manifest never enter Git. Operator receipts retained on server.

| Artifact | Bytes | SHA-256 |
| --- | ---: | --- |
| Partial application data dump | 334058724 | `8664cbb23dc5f654cf8fe31580325d5b77f3ed5827d4cda3fde7c57a195e3718` |
| Cold full datadir archive | 673966080 | `da7ced551130172970e45b74b07c8821fa1cb3e7b47350040d06b6656cc92011` |
| Complete pre-upgrade recovered application dump | 334058834 | `969b6de094df8f6dbec55c3096cab36bdf3d1582fcdc07fed57e4edad6975db5` |
| Complete post-upgrade application dump | 334058834 | `a0cfa523f96fbb9281066b26fb9339eee08d5e3bc89c4e43b8b58e542204c79a` |

- Cold archive includes numeric ownership, ACLs, xattrs and sparse files, tar compare passed against original and both extracted clones. Separate rollback clone with same pinned image reproduced ERROR 1558 and all 89 extended application table checksums. Private manifest SHA-256 `80bef942c42b0b76f25c525f2e84c867eb497dd37ba31bfba814c0ea0adc2dec`. Raw pre-upgrade mysql.proc inventory: 53 system routines (2 mysql, 51 sys), no application routines. This was checked before repair, not inferred from failed metadata.
- Networkless, socket-only repaired clone: native upgrade all eight phases OK, restart and 89/89 checksums equal. mysql.proc 22 columns; application routine/event/trigger counts zero. Existing grant rows across old columns unchanged, global_priv and other checked privilege-table checksums unchanged. mysql.db whole-table checksum changed with system-table schema upgrade. Complete application dump explicitly includes routines/events/triggers; fresh compatible isolated logical restore 89/89 checksums equal. Cold rollback baseline separately proven. Before source mutation the cold archive was compared again and its receipt and rollback plan retained.
- Actual DEV datadir upgraded with the same pinned image in a temporary maintenance container, no network/ports and socket-only, original DB container stopped. Eight phases OK; 89 application tables OK. Maintenance restart: 22 columns, 53 system routines, successful routine enumeration, no ERROR 1558, all 89 table checksums identical, privilege checksums match the repaired clone. Complete post-upgrade dump and fresh isolated logical restore again 89/89 equal. Original DB container restarted with read_only OFF and event scheduler OFF; 22 columns, routine count 53 and 89/89 application checksums confirmed **before** web resumed.
- Original DEV web/nginx/DB running; HTTP /login, /games, /stats and /shoutbox 200. `migrate:status` unchanged, two previously pending additive migrations `2026_12_05_010000_create_qa_duplicate_fixture_events_table` and `2026_12_06_170000_create_internal_qa_developer_audit_table` not applied (out of scope). No historical fixtures classified. `scripts/dev-mariadb-maintenance-browser.cjs` actual live HTTPS Chromium: 22 successful page checks, 210 layout checks, guest DE/EN/ES, authenticated QA DE, Classic/Modern, five widths; private collection retained and guest 404 in all three locales, no publication controls. Only login/session and normal read telemetry; no content writes, downloads or external requests.
- Rollback not needed. Five temporary maintenance/restore containers and their derived data dirs removed after verification; temporary credential files removed, private backup files retained. No production access or modification. No claims of production backup/restore or privacy approval. #615 DEV operational acceptance passed, issue closure conditional on the new remote CI.
