# Laravel 13 — DEV follow-up and remaining acceptance (#806)

10.12.2026, dev b6357aca. CI 48622612865 finished 4/4 success, including full PHPUnit, integrated HTTPS browser, database backup/restore, playtime restore erasure, both dependency audits and worker jobs. #805 CLOSED, #806 OPEN.

Actual DEV: web and retention worker report Laravel 13.46.0, both running, restart count 0, started 18:53:13Z and 18:53:29Z respectively. No pending migrations. Existing pinned Playwright v1.56.1-noble with read-only script/package mounts and disposable bridge containers:
- dev-discovery-guest-regression.cjs PASS: 12 journeys, 60 layouts, 12 parity checks, 12 archive HEADs, 24 privacy checks, 3 invalid paths.
- dev-search-composition-browser.cjs PASS: 12 journeys, 30 layouts (synthetic DOM composition, not native OS IME).
- dev-search-privacy-browser.cjs PASS: 6 pages, 60 layouts, 3 keyboard detail navigations with no Referer.
- dev-archive-download-headers.cjs PASS: 3 HEAD checks, 1 discovered public download.
- Total 150 additional layout checks in DE/EN/ES, both themes, five widths, 27 functional journeys. Zero content writes, archive GETs or player launches. Prior 90 guest layouts are distinct.
- Actual HTTPS guest POST /login and /logout, no token or session cookie, with Origin https://dev.rmarchiv.de and Sec-Fetch-Site same-origin: both 419. No credentials sent. This does not substitute for authenticated CSRF tests.

No dependency, configuration, schema, cache, proxy or PROD changes in this follow-up. Previous rollback backup retained, see [cutover evidence](2026-12-10-laravel13-dev-cutover.md). No fresh backup needed for these read-only checks.

## Remaining manual QA acceptance
Previous authorized QA browser calls were rejected by tool security before execution. No new attempt or alternative access path used. Owner may verify via normal UI on DEV with the designated QA account:
1. Guest visits /savegames/manager, redirects to login. Successful QA login, intended redirect and reload; /user_settings and /messages accessible.
2. Owner views /users/perm/role, /users/perm/permissions and /users/perm/user without 403/500; no assignment edits.
3. Classic/Modern at desktop and mobile widths (1440 and 390 CSS px) on protected pages. Verify DE/EN/ES via normal locale selection where supported; record actual language if account preference overrides browser language.
4. Sign out via normal UI, confirm protected page redirects again. Check Remember Me restoration and revocation where feasible. No content writes, downloads or uploads.
Record date, actual version, paths, locale/theme/width coverage and errors only; no passwords, tokens, cookies, HTML exports or personal data. Identify any untested case. Isolated full authenticated CI passed but does not replace live acceptance. Keep #806 open until sufficient authorized live QA evidence; ordinary roadmap remains paused under ADR-0017. Live audit remains covered by exact installed lock audited in separate staging and CI, not a successful DNS-dependent live container audit.
