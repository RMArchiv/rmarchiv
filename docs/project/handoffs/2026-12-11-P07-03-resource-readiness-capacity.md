# P07-03 — #843 actual 100000 / 100001 readiness boundary

11.12.2026. Parent #430. #838 CLOSED after exact CI 48807232820 4/4 green and the read-only local/DEV evidence documented on the issue. #839 remains open while CI 48810951245 verify runs (3/4 jobs green at start of this work).

## Test
New tests/ResourceReadinessCapacityTest.php. Uses RefreshDatabase and the disposable isolated MariaDB test DB only. Inserts 100000 actual synthetic resources rows in 100 batches of 1000, with a synthetic owner and fixed inert metadata. Calls the actual Artisan command with its production 100000 cap. Exact 100000 succeeds and reports total/linkable/unknown_content_type=100000, zero unaddressable or external/local path classifications, no file metadata scan, no private fixture marker and no release authorization. Adds one more actual synthetic row and reruns the same command. Exact 100001 returns failure and only the generic refusal, with no JSON or partial catalog counts. Database count confirms 100001. No mock, fake repository, changed cap or DEV database. No application behavior changed.

## Evidence
Disposable local Docker network only, rmarchiv-local-test-db healthcheck passed in prior session. PHPUnit 1 test / 13 assertions PASS. Actual command inventory runtime for exactly 100000 rows measured with hrtime at 290.7 ms in this run. Full test elapsed 5.013 seconds, peak PHP memory 81 MB. Initial PHP fatal due to helper name colliding with inherited TestCase::seed was corrected by renaming helper; no assertions or command behavior weakened. Remote CI required. git diff --check and PHP lint pending at commit.

## Remaining
#840: add actual scale measurements for the enabled metadata-filter path at its existing 1000 resource candidate / 1000 accepted claim caps and 250 maker option cap. Preserve fail-closed behavior, conflict/revocation, list/grid parity, pagination and DE/EN/ES Classic/Modern browser journeys. Do not enable on DEV or change policy. #837: offline-only guarded QA-runner preparation; actual log reads/QA writes remain prohibited pending operator response. Operator decisions for #818/#842, #820/#827, #837 and #841 remain unexecuted.
