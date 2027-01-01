# Test results

**Current result, 2027-01-02:** all 17 test scripts pass after a fresh installation on MariaDB 12.3.4 and on MySQL 9.7.4, with PHP 8.6.1. Details: the last entry below. On 2027-01-01 the installation was also tested on MySQL with PHP 8.1.34; see Phase H in [the technical report](FINAL_TECHNICAL_REPORT.md).

The rest of this file is a log in the order of the work. Early entries describe the state at that time.

## Log

No application tests have been run. Test runner is pending.

Bootstrap check: PHP lint passed for config.php, public/index.php and tests/run.php. php tests/run.php passed its UTC timezone check. No functional tests exist yet.

PHP lint passed for bin/setup.php and bin/seed.php. Setup and seed have not been executed or functionally tested.

T0: php bin/setup.php and php bin/seed.php exited 0; PHP lint passed for bin scripts. Functional report and synchronization tests remain pending.

T1: php tests/run.php passed isolated temporary-table tests for invalid filters including injection, totals, empty results and stable paging. Local HTTP: report 200, lookup limited to 100, sub-three-character query empty, wildcard and injection inputs empty, known exact prefix returned one. Posted CSV: 5,000 records, total 2,502,450. Invalid status returned 400. No cold-cache or 100,000-row benchmark yet.

T2: local tests passed authentication failure, duplicate delivery, conflicting key, timeout after remote commit followed by successful retry, and malformed response followed by successful retry. The first test shell returned exit code 1 despite printing passing checks; the individual checks and follow-up malformed test completed as recorded. The initial PowerShell secret generation failed and was corrected. Synthetic integration records remain in the dedicated databases.

T3: php tests/reconcile.php passed isolated temporary-table checks for matching, duplicate imports and entries, missing references, amount and currency mismatch, ambiguous deposits, invalid CSV rollback, and repeat run audit counts.

T4: php tests/assets.php passed temporary-table tests for expiry boundary, extension, repeated job, manual return and permanent reassignment.

T5: php tests/inventory.php passed isolated checks for UTC month boundaries, immutable same-month repeat and new-month counts.

T6: 100,000-row dataset generated successfully with free-space checks; php bin/benchmark.php completed. Automated php tests/sync.php and php tests/sync-worker.php both completed with exit 0 against a local test-mode server, including timeout after commit and malformed response recovery. See docs/BASELINE_BENCHMARKS.md for measurements and cold-cache limitation.

Review phase, 2026-12-30, code at commit 26a7493: PHP lint passed for all files. tests/run.php, reconcile.php, assets.php, inventory.php, sync.php and sync-worker.php all exited 0. HTTP smoke checks: report 200, NUL byte in date 400, invalid status 400, lookup 200, GET on remote.php 405. Through Apache: .env, .git/HEAD and tests/run.php 403, public/index.php 200.

sync-worker.php first failed because the servers already listening on ports 18880 and 18881 were not in test mode. It passed from an export of the same commit, with only the port changed to 18895 and a server started with DEMO_TEST_MODE=1.

Two workers started together on 12 records made exactly 12 attempts. Skipped, not passed: truly parallel remote inserts, concurrent inventory snapshots, cold-cache benchmark, access to Apache from another machine.

Phase C: independent PHP lint and report/reconciliation/assets/inventory tests passed. Synchronization API and worker tests passed from a temporary export on port 18883; zero due records were confirmed first. Apache actual project path: .env, .git/HEAD and tests/run.php returned 403; public/index.php returned 200. Posted CSV had 50,000 rows, total 25,024,500.00. Initial test-server and clean-config invocations failed due to paths with spaces and passed after correction; an initial test-loop path and Apache URL were also corrected. Fresh .env.example parse and read-only connection passed; clean database creation and seed not rerun. See FINAL_TECHNICAL_REPORT.md for limitations.

Phase D, 2026-12-30: PHP lint and tests/run.php, reconcile.php, assets.php, inventory.php, sync.php, sync-worker.php and ui.php all exited 0. sync-worker.php ran from a temporary copy with port 18895 and DEMO_TEST_MODE=1. ui.php failed once on the empty CSV described in DEVELOPMENT_LOG.md and passed after the fix. Apache returned 403 for .env, the PHP files in the root, bin/, tests/ and docs/, and 200 for public screens. Browser and timing results are in UI_AUDIT.md. Not tested: other browsers, screen readers, access from another computer, simultaneous browser actions, a fresh installation.

Phase E CSV: php tests/csv.php passed formula text, unmodified numeric amount and simulated fetch failure; php -l csv.php and public/collections.php passed. Local posted export: HTTP 200, 50,000 rows, total 25,024,500, 3,372,331 bytes.

Phase E review: php bin/migrate.php applied 001_review_decisions and a second run reported already applied. php tests/review.php, php tests/review-race.php and php tests/ui.php passed. The race test retained a small fictional fixture. Existing UI test now requires no pending bank entries before starting; it is not isolated against a concurrent importer.

Phase E jobs/assets/inventory: php tests/jobs.php passed isolated history, failure, repeat and lock checks. php tests/assets.php and php tests/inventory.php passed actor-audit checks. php tests/ui.php passed authenticated asset and inventory actions, actor audit and CSRF checks; snapshot job confirmation was checked without changing the current monthly snapshot. Migrations 002 and 003 applied to the dedicated demo database.

Phase E security: php tests/auth.php passed persistent throttle lockout and recovery; php tests/sync.php passed duplicate/conflict and case-distinct key checks; php tests/ui.php passed login/session/CSRF and UI checks. Migrations 004/005 applied and reran successfully.

Phase E stale lease: php tests/sync-lease.php passed a coordinated two-process stale finalization with one fictional fixture retained. tests/sync-worker.php passed timeout, malformed response, unauthorized, invalid request and requeue against a temporary local port 18884 test server; no due records existed before the run.

Phase E: php tests/sync-parallel.php passed concurrent duplicate delivery through two independent loopback servers; both responses used one ID and the remote table had one row. One synthetic fixture retained.

Phase E: php tests/snapshot-race.php ran two coordinated PHP processes against isolated synthetic tables inside the demo DB: one capture, one duplicate and four status counts; test tables retained. php tests/sync-lock.php verified a concurrent sync process is rejected. tests/sync-worker.php passed on separate local port 18886 including timeout, malformed, 401, 400, requeue and stored HTTP status; UI tests verified sync and import actors and matching only the selected import while a separate pending fixture remained unchanged. Existing monthly inventory snapshot was not rewritten by the tracked CLI repeat. Local API secret rotation was followed by passing tests/sync.php.

Phase E E10: php tests/lookup-access.php passed local and simulated non-loopback cases; local lookup HTTP 200 and invalid UTF-8 HTTP 400. Apache actual project paths .env, .git/HEAD and tests/ui.php returned 403; public/index.php returned 200. Four encoded traversal variants against the local PHP server returned the HTML index (HTTP 200) without environment-key lines; no external host was probed.

Final Phase E bounded-job check: php tests/jobs.php passed a one-row limit against two isolated bank fixtures; php tests/ui.php passed with browser matching limited to 100. tests/sync-worker.php passed timeout, malformed, 401, 400, requeue and HTTP-status checks after sync's combined exhausted/new-record limit was set to 100; server ran on local port 18887.

Phase E final: all PHP files linted; the 16 listed core, UI and parallel-process scripts passed in one final run, and the sync worker regression passed separately on test-mode port 18887. Migrations 001-007 replayed as already applied. Fresh clean-database creation was not attempted without approval. Full commands, results and limitations: docs/PHASE_E_VERIFICATION.md.

Phase F, 2026-12-31: all PHP files linted. The 16 core, UI and concurrency scripts in tests/ exited 0, run in independent groups with ui.php last. sync-worker.php exited 0 from a temporary copy on port 18895 with DEMO_TEST_MODE=1. tests/ui.php gained checks for the Decide link, an invalid entry and the possible asset actions. Apache returned 403 for .env, .git/HEAD, ui.php, tests/ui.php and docs/UI_AUDIT.md, and 200 for public/index.php and the new icon. Browser checks are in UI_AUDIT.md. The tests and the browser run left fictional records: DEMO-1001 to DEMO-1003, a deposit INV2098, two review decisions and a returned transfer of Projector 02. Not run: benchmarks (the report SQL did not change), a fresh installation, other browsers.

Phase G, 2026-12-31: 60 PHP files linted; all 17 test scripts passed, with sync-worker isolated on test-mode port 18888 after zero due records were confirmed. Parallel sync delivery, stale lease, concurrent review and snapshot checks passed with retained synthetic fixtures. Eleven screen routes and representative local assets returned HTTP 200; Apache private paths returned 403, public index 200. Migrations 001–007 reported already applied. Browser connection unavailable; independent visual interaction/mobile navigation and fresh install skipped. Benchmark and exact scope: FINAL_TECHNICAL_REPORT.md.

Conditional joins, 2027-01-02, code at commit 639b5a5: all 17 test scripts passed on fresh installations of MySQL 9.7.4 and MariaDB 12.3.4 with PHP 8.6.1, sync-worker last against a test-mode server. PHP lint passed for 60 files on 8.1.34 and 8.6.1. Six screen addresses returned 200 without PHP warnings; the posted CSV had 50,000 rows. Totals, export rows and two pages were identical to three earlier versions for 81 filter combinations.
