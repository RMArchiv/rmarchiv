# Übergabe — 2026-12-08 / P01-04.01 (#738)

- IN_PROGRESS, independent slice of #449. Starting revision `ae49c129`. DEV-only `scripts/dev-backup-transfer.cjs` streams the response and checks independently supplied size/SHA-256; no persistent archive, redirect, credential output or production endpoint.
- Five test groups cover success, non-200/redirects, size/hash mismatch, broken streams and invalid input. Remote CI registered; local Node command denied by policy, not bypassed.
- Operator usage: `node scripts/dev-backup-transfer.cjs ID SIZE SHA256 PRIVATE_TOKEN_FILE` only with authorized synthetic DEV fixture and independently known expected values. No real transfer or token configuration attempted. #449 and #647 remain open for their distinct operator evidence.
- Next: verify remote CI, then authorized external DEV evidence or next independent #452 scope. Rollback: revert this commit; server routes/storage unchanged.
