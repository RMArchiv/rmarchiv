# Laravel 13 — persistent header logo cache regression (#806, #805)

Base b38b9012, CI 48595840392 completed failure: verify failed only at Isolated HTTPS browser session regression. PHPUnit 566 tests / 31049 assertions PASS, Composer audit no known advisories, NPM zero vulnerabilities, mariadb-upgrade/historical-qa/rar-worker PASS. Integrated HTTPS phase passed upload, backup lifecycle, guest navigation and member contribution/logo upload. After positive logo vote and before new logo-admin login, locator #email timed out.

## Reproduction and correction
The header directly cached the query builder stdClass result under header.random_logo. With cache.serializable_classes=false, warm file cache yields incomplete class and the Blade property access raises HTTP 500. New feature regression against the unchanged Laravel 13 candidate reproduced 500 and the exact incomplete-object exception. No deserialization allowlist expansion or audit/CI bypass.

App\\Support\\HeaderLogo caches only four scalar fields under the new header.random_logo.v2 key, preserves random positive-vote selection and ten-minute TTL, checks shape before rendering and falls back safely on malformed data/cache failure. No unnecessary filename in cache. LogoController invalidates new and legacy keys after successful new vote or deletion (legacy key also invalidated for rollback). Existing vote permissions, selection, author link and soft deletion unchanged. Browser assertion now explicitly verifies HTTP 200, exact login URL and selected logo before filling the fresh admin login; previous checks retained.

## Verification
- Existing isolated rmarchiv-local-test internal network verified: solely rmarchiv-local-test-db, healthcheck passed. Reused Laravel 13 and 12 test workspaces, synthetic data only. RemainingAccessPolicyTest|FrameworkUpgradeTest|SiteNavigationTest|CatalogQueryBudgetTest|DevProxySessionTest on Laravel 13/PHPUnit 12 and Laravel 12/PHPUnit 11 each 24 tests / 470 assertions PASS.
- New real file-store feature test: no-logo fallback, successful vote, cold and warm cache, legacy object ignored, exact scalar projection, no header logo SQL on warm guest login, malformed object falls back, admin soft delete invalidates both keys and removes header. JS syntax check in pinned Playwright image, git diff --check PASS.
- Actual live DEV still Laravel 12.74.0, public /login status 200. No live vendor replacement, DB mutation, proxy or feature flag changes. Source checkout changes are compatible with both versions; no fresh DEV-authenticated acceptance or full local browser suite claimed.

## Next
Push only dev. Full remote CI must be green including unchanged HTTPS sequence and all later checks; if red, repair first. Then proceed with verified backup/rollback and actual DEV Laravel 13 runtime migration according to previous handoff and ADR-0017. #805/#806 remain open. No PROD rollout. No global cache flush. Code-only rollback of this fix would reintroduce the warm-cache error under restrictive deserialization and is not a valid Laravel 13 release candidate.
