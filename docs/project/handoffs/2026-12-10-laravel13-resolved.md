# Laravel 13 — audited candidate and compatibility fixes (#805/#806)

10.12.2026; base dev a650dc91. Latest stable verified through GitHub Releases API: v13.46.0 (08.12.2026). Packagist PKSA-4hy6-m98j-dz9f now reports >=12.45.0,<12.68.0|>=13.0.0,<13.27.0, unlike the previous malformed range. No security bypass, platform ignore, vendor patch or CI weakening.

## Implementation
- Isolated resolver with manifest Laravel ^13.0, PHPUnit ^12.0: `composer update laravel/framework:13.46.0 phpunit/phpunit --with-all-dependencies --no-install --no-scripts --no-plugins --no-interaction` succeeded (1 install, 44 updates, 3 removals). Lock Laravel 13.46.0, PHPUnit 12.5.48. PHP 8.4.27. No known security advisories on the new lock. Copied tested manifest and lock into dev checkout, not installed into live DEV vendor.
- Cache: explicit serializable_classes=false, existing prefix and PHP session serialization retained. Application cache payloads and Laratrust permission/role records use arrays/scalars; real temporary file store regression checks array round trip, object rehydration rejection and owner/member cold/warm authorization. No cache policy relaxed.
- Dingo 4.8 inherits Laravel RouteListCommand. Laravel 13 signature replaces Dingo options, causing protected option not found. App-owned command binding retains API inventory, JSON, path/version/protection options, sort/reverse/short. Also fixes null rows sorted before filtering. Existing access matrix assertion unchanged. No vendor edits or API access changes.
- Laravel 13 origin shortcut would accept missing token on same-origin requests. Keep RMArchiv's existing token requirement via hasValidOrigin override returning false (token fallback still enforced); existing service exceptions and custom DEV cookie unchanged. New login tests for same-origin/same-site/cross-site with missing/wrong tokens; valid token login and logout, missing/wrong logout retains session. No new origin-only authorization.
- Search pagination: actual SQL trace confirms Laravel 13 quotes the count alias `aggregate`. Test recognizes both exact quoted/unquoted aliases; query-count and result assertions remain unchanged. No search implementation change.

## Verification
- Separate candidate checkout from git archive, isolated test DB and internal network. Existing built frontend artifacts copied for local PHPUnit (not a fresh frontend build). Composer install --no-scripts, validate --strict --no-check-publish, check-platform-reqs and audit --locked all passed. Live DEV/PROD DB, env, proxy, archive and vendor not touched.
- Full local Laravel 13 suite before final CSRF and count-regex corrections: 566 tests, 29937 assertions, 1 failure (SearchPaginationTest line 119), 18 pre-existing CI-only skips. No other failures. Diagnostic targeted run confirmed exactly one count query on out-of-range page. Final targeted suite (SearchPaginationTest, DevProxySessionTest, FrameworkUpgradeTest, RouteInventoryTest) on both Laravel 13/PHPUnit 12 and Laravel 12/PHPUnit 11: each 11 tests / 898 assertions, all passed. No final full rerun claimed; remote CI must cover final state.
- Existing integrated HTTPS/browser, worker, restore, npm audit and CI-only tests remain required, unmodified CI gates. No live DEV browser acceptance of Laravel 13 yet. #805 and #806 remain open. No normal roadmap progress claimed.

## Follow-up CI 48595840392
Full remote PHPUnit 566/31049 and both audits passed; HTTPS browser failed on fresh login after logo vote. Persistent stdClass cache regression reproduced and corrected; see [header cache handoff](2026-12-10-laravel13-header-cache.md). The final remote acceptance remains pending.

## Next gate / rollback
1. Green full remote CI on this commit, including both audits and existing integrated browser/worker/restore tests. Fix any red run first.
2. Before live DEV migration: verify runtime and environment isolation, snapshot previous app/vendor plus lock and DEV database using existing approved backup/restore procedure, verify backup and document rollback; prepare new vendor from exact audited lock in isolated location. Do not copy fixture env/data. Preserve storage, session/cookie names, feature flags, DB schema and proxy. Verify install and platform requirements; coordinate cutover only to DEV. If any smoke/role/locale/browser test fails, restore previous compatible code/vendor and caches, use DB restore only if needed under existing runbook. No production rollout or data writes as part of this candidate.
3. Post-cutover verify actual `artisan --version` and installed vendor, platform/audit, DEV public/authenticated role and browser regressions. Confirm no new 500s and no route/feature/authorization regression. Only then mark appropriate issues complete.

Source: https://packagist.org/api/security-advisories/?packages%5B%5D=laravel%2Fframework ; https://github.com/laravel/framework/releases/tag/v13.46.0 ; ADR-0017.
