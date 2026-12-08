# Übergabe — 2026-12-08 / P04-06

- Status: IN_PROGRESS (#737), parent gate open.
- Branch / Ausgangsrevision / Implementierungscommit: dev / 4124f935 / accompanying commit.
- Ziel: actual disposable MariaDB and synthetic storage restore must fail CI on exceptions or missing phase receipts.
- Änderungen: `.github/workflows/ci.yml`, both `scripts/ci-*-restore.php` entrypoints; isolated configuration, explicit nonzero exception handler, migrated empty schema before PHPUnit, positive receipts and negative exit regression for both scripts. No deployed settings or data changes.
- Entscheidungen: ADR-0015 and existing isolation boundaries unchanged; #736 remains blocked by denied private clone provisioning, no workaround.
- Tests: full log of 47955930021 confirms false success; `git diff --check` passes. Direct PHP lint denied by shell policy; CI performs PHP lint and actual restore. Remote CI pending at commit time, do not accept previous green conclusion as restore evidence.
- Manuelle Prüfung: https://dev.rmarchiv.de/games HTTP 200; no UI changes.
- Blocker: #736 physical named DEV restore of new journal still outstanding; real second-host evidence and S1 restricted delivery decision remain. No production or proxy changes.
- Rollback: do not revert fail-closed checks to obtain green; fix actual failing phase. No live data migration from this patch.
- Git: only resumed #737 changes and accompanying status/issue/handoff staged; regular push to dev.
- Next: inspect actual CI phase receipts and fix failures; then #736/#647/#652 and gate #415.
