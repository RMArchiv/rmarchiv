# Übergabe — 2026-12-08 / P01-04.04 (#740)

- IN_PROGRESS, independent #452 scope. Starting revision `a93c37c4`. PlayerArchive now opens read-only ZIPs with CHECKCONS, matching existing upload/index paths. No change to archive size, member size or concurrency limits.
- Synthetic HTTP regression: valid read, inconsistent local header filename rejected, original test bytes and historical index retained. PHP lint 2/2 and diff-check PASS; full isolated remote CI pending. No DEV archive or database mutation.
- Next: verify CI, review remaining #452/#465 acceptance and compatibility/performance of structural check on representative synthetic archives. #738/#739 await CI confirmation; operator boundaries unchanged. Rollback: targeted dev revert. No schema, production or proxy change.

Acceptance addendum: technical scope DONE under ADR-0007, `541d4beb` / [CI 47987330831](https://github.com/RMArchiv/rmarchiv/actions/runs/47987330831) completed/success 4/4. See [consolidated acceptance](2026-12-08-P01-04-archive-transfer-acceptance.md) for verified scope and remaining parent criteria.
