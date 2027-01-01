# Phase E backend completion and verification

Phase D started at a23caaa and ended at 0727ebd. Independent pre-fix findings: docs/UI_BACKEND_REVIEW.md (initial commit 42fa09b, subsequent E08, E09 and E10 recorded before fixes). Existing baseline and optimized tags and evidence remain unchanged. There was no remote or push in this phase.

## Implemented and verified

- Reconciliation: signed-in CSRF-protected exact unique manual match or dismissal, immutable imported values, actor/time/reason, transactional audit, bounded late-deposit recheck, and per-import matching. Two-process test produced one decision and one rejection. Browser matching is bounded to 100 rows; CLI to 3,000. UI regression verifies another pending import remains untouched.
- Jobs and actions: persistent running/success/failed history, actor, counts, sanitized error, concurrency guards and bounded processing. Sync uses a local file lock, not a database lock during HTTP, and handles at most 100 records per run. Asset expiry and snapshot jobs use the existing rules; asset and inventory UI actions have actor audit. HTTP status is recorded without response bodies. A process that is killed may leave a running job entry; the history status reflects that uncertainty, and success means the run completed, not that every remote record succeeded. No scheduler is installed.
- Security: persistent shared sign-in throttle, session ID regeneration and CSRF checks, UTF-8/date validation, local-only lookup and API, actor audits, formula-like CSV text protection with numeric values unchanged, and sanitized streamed-export failure handling. Already-sent CSV bytes cannot be recalled or its HTTP status reliably changed after streaming starts. The local demo API secret was rotated and the local API test passed; its value is not recorded here. Read-only screens still require loopback but not sign-in, by design. Apache access rules require AllowOverride; only local Apache was tested.
- Synchronization: idempotency key columns use case-sensitive collation. Stale finalization is conditional on the claimed attempt and generation. Parallel tests used two independent local API servers and coordinated PHP processes. These tests do not simulate a network partition or wait out the full lease duration.
- Installation: `php bin/migrate.php` applied versions 001-007 to the two existing named demo databases and replayed each as already applied. Setup is non-destructive and migration follows the module schema commands; see README. The existing environment path contains spaces and temporary-server tests succeeded with it.

## Tests and evidence

Final lint passed for all PHP files. The following scripts passed: tests/run.php, csv.php, auth.php, lookup-access.php, reconcile.php, review.php, assets.php, inventory.php, jobs.php, sync.php, sync-lock.php, sync-lease.php, sync-parallel.php, snapshot-race.php, review-race.php and ui.php. tests/sync-worker.php passed separately on local test-mode port 18887 with timeout, malformed response, 401, 400, requeue and HTTP status checks. Tests involving workers leave fictional records; snapshot-race creates uniquely named synthetic test tables in the existing demo DB and retains them. They did not create another database or delete user data.

Local Apache HEAD requests returned 403 for `.env`, `.git/HEAD` and `tests/ui.php`, and 200 for `public/index.php`. Local PHP server traversal-shaped URLs returned the index HTML and no environment-key lines; this is not a test of other servers. Invalid lookup UTF-8 returned 400; simulated non-loopback lookup returned 403. Upload header, content and size checks, XSS escaping, SQL/filter validation, sign-in, session rotation, CSRF and browser action checks are in the test suite. No other machine, real API or production data was probed.

Phase E warm SQL comparison: nine alternating Phase D runs median 52.661 ms and nine Phase E runs median 50.361 ms on the same 100,000 synthetic rows; peak PHP memory 2,097,152 bytes. Same query results and plan; no material regression observed in this small local sample. Full timings and limitations: docs/PHASE_E_BENCHMARKS.md. Cold cache, more than 100,000 rows and parallel-user performance were not measured.

## Explicitly skipped clean-install test

Update: fresh installations were tested later, in Phase H of [the technical report](FINAL_TECHNICAL_REPORT.md).

Creating isolated fresh databases under temporary names was not approved. The current setup and connection allowlist hardcode `portfolio_ops_demo` and `portfolio_ops_remote_demo`; both already contain demo data and setup refuses to overwrite them. No clean install, reset, schema drop or new database was attempted. To perform this test safely, first obtain owner approval specifically for two new temporary database names and their lifecycle; verify affected-drive free space; use an isolated test copy configured to allow only those names; run fresh setup, module schema commands, migrations, seeds and tests with small fixtures; inspect results; do not delete the databases without separately authorized cleanup. The existing demo upgrade was exercised without resetting data.

## Remaining limitations and gate

- Review-entry and deposit selectors show at most the latest 100 eligible rows; older entries may require CLI/database-assisted investigation until the selectors are expanded.
- Local loopback read screens do not require sign-in. The demo is not designed as a multi-user or internet-facing application.
- No full clean-database install, cold-cache benchmark, remote-machine access test or real external API test was performed. No test proved every possible concurrent/network failure.
- Synthetic integration records and uniquely named snapshot test tables remain; no silent cleanup/reset was performed.
- Original review's covering-index opportunity was not revisited; no production performance claim is made.
- During final work a PowerShell credential-scan variable collided with an automatic variable and a commit command had a variable-colon interpolation parser error. Both commands were corrected and rerun; no secret was printed and no partial commit resulted from the parser error.

The next phase was the visual polish by Claude Code (Phase F).
