# Historical QA transfer rehearsal (#617 / #690 / #693)

**No DEV transfer authorised.** The isolated command binds the precise known inventory and owner to a digest. A fresh dry-run on DEV uses an explicit read-only transaction; the force path is restricted to the disposable test DB and requires the exact digest. Two game + two developer flags and their audit records are the only intentional transfer changes. The preserved digest ignores flag and parent update timestamp differences; source byte hashes are independently verified in synthetic CI. Any unexpected dependent ID, identity or digest mismatch fails closed. The actual DEV backup/restore evidence and Marcel's explicit release remain prerequisites. DEV force is not implemented/enabled.

## Historical script coverage

The consolidated `ci-historical-qa-browser.cjs` uses reconstructed historical IDs and original synthetic bytes, not a copy of live data. It first proves the unclassified baseline, then executes the audited isolated transfer, then exercises guest/member/owner in DE/EN/ES, both themes and five viewport sizes. Existing feature tests independently cover mutation and validation contracts. The original live scripts are not executed or treated as proof; their historical public-positive assumptions cannot be reused after classification.

| Original script family | Consolidated isolated coverage |
| --- | --- |
| discovery-journey, game-share, related-games | public positive control, related exclusion, historical owner-only detail, no canonical/share image for internal QA |
| release-overview, game-gallery, game-reviews, game-context | exact five release states and recommendation, private screenshot access, comment/vote separation, historical activity IDs |
| legacy-index, search-typos, search-index-independence | public positive exact and typo queries; role-scoped QA autocomplete and public API denial; no external index dependency |
| alias-curation | owner historical alias forms and audit, member denial; feature tests retain mutation/revision coverage |
| collection-order, collection-visibility, collection-editor | private historical list items, owner editor, no publish/share control; feature tests cover writes |
| library-browser, library-markers, library-saves | owner note, markers, empty save state, unrelated member exclusion |
| playtime-ui | owner-only manual form and zero baseline; existing isolated manual-write/restore tests remain |
| archive-provenance, archive-status | source list/create and 8 status criteria; member denied |
| home-discovery, search-history | public ordinary shout versus reserved marker, local opt-in search history and public positive result |

This is a consolidated boundary matrix, not a claim that every original standalone script's individual performance, accessibility or mutation assertions have been ported verbatim. Existing independent feature and runtime suites remain enabled. New findings #694 (private developer name in literal/fuzzy game search) and #695 (QA share metadata and effective list privacy) are fixed with feature tests. #692: cold snapshot tar command missing operand in CI 47679348283, fixed with explicit dot member. No live upgrade.

## Remaining gate

Complete remote CI is required before declaring the isolated rehearsal accepted. Live backup/restore proof, actual historical transfer and subsequent live boundary verification remain separate and blocked until explicit approval. #415 and #618 unchanged.

## Expanded isolated matrix

Dedicated `historical-qa` CI job with its own disposable MariaDB, independent from the prior browser/runtime job. Added public home and filtered list/grid parity, actual synthetic QA ZIP SHA-256, exact negative/positive HEAD outcomes, reversible owner collection sorting/library state/manual time, scoped axe and No-JS controls. Final checks require restored order, marker/note and zero manual time, exactly one additional synthetic download, untouched bytes and original classifications. #696 records the conflict between the historic proposed Owner exclusion and already-accepted role-scoped staff web catalogue/search access. Preserve existing staff-only visibility until the contract is explicitly clarified, public API and nonstaff exclusions remain mandatory. No original live script writes and no real transfer. MariaDB job 146183803464 in run 47681638365 verified the cold snapshot manifest, repaired clone, complete restore and untouched source; #691/#692 closed. #615 remains blocked.
