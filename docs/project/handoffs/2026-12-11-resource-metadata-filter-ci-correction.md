# #830 — deterministic resource metadata filter pagination

11.12.2026. Base 53510307. CI 48779327223 (#827) 4/4 green; parent candidate remains gated. CI 48780573886 (#828) 3/4 green, browser verification running. CI 48781392984 (#829) 3/4 green, verify failed in PHPUnit, 607 tests, 34463 assertions, exactly one failure at ResourceMetadataFilterTest.php:81.

## Root cause and correction
The title-sort contract uses created_at DESC as a secondary key and ID ASC for equal timestamps. Fixture resources used now() per insert while expecting all 28 IDs in insertion order. The failed order placed the last 14 newer resources first, consistent with crossing a second boundary. Set fixed equal timestamps for resource fixture rows, retain every exact original assertion, then explicitly move the last 14 to the next second and assert the resulting exact order across both pages in both list and grid layouts. No production code, sorting contract, test exclusion or workflow change.

## Evidence
Local isolated Laravel 13 workspace, internal test network with only test DB, healthy MariaDB. ResourceMetadataFilterTest, ResourceListingTest, ResourceMetadataProjectionTest, ResourceCollectionPrivacyTest, ResourceCollectionsTest: 13 tests / 801 assertions PASS, PHP lint clean. Remote #829 restore step log explicitly confirms partial/nontransactional schema rejection, pre-collection SQL backup, actual migration and synthetic collections, replay and migration without resurrecting erased collections PASS. Whole CI remains red until correction passes full suite and browser checks. No live migration, production, proxy or credentials changes. Resume HTTP implementation only after priority correction is verified.
