# Final technical report

## Executive summary and scope

This is an independent, AI-assisted Core PHP demonstration using synthetic data, not production or historical employer code. Phase C independently inspected the baseline-to-optimized diff and Claude Code's review evidence, reran representative tests, and measured the optimized query. Core checks passed. Owner review and authorization to publish remain pending. Do not infer professional experience or a human correction from this repository.

Baseline `fb6d574` (`v0.1-baseline`); review findings `4ffb67d`; optimized `954cf8b` (`v0.2-optimized`). No remote or push was configured during verification.

## Architecture and original implementation

PHP 8.x, mysqli, MariaDB/MySQL, minimal HTML and JavaScript; local web root is `public/`. `portfolio_ops_demo` stores collections, synchronization state, deposits, assets and snapshots. The separate `portfolio_ops_remote_demo` simulates System B. Writes are CLI-driven; the remote endpoint accepts authenticated local POST requests. The original implementation provided a paginated report, prefix lookup, outgoing sync with idempotency and bounded retries, streamed bank CSV matching, asset expiry and monthly snapshots. Baseline measurements are preserved in `docs/BASELINE_BENCHMARKS.md`.

## Review findings and verification

Original findings and evidence precede changes in `docs/CODE_REVIEW.md`; detailed before/after evidence is in `docs/OPTIMIZATION_REPORT.md`.

| ID | Claude correction and commit | Phase C verification |
|---|---|---|
| F1 | Deny project-root web access; CLI guards (`819f268`) | Apache HEAD on `.env`, `.git/HEAD`, `tests/run.php`: 403; `public/index.php`: 200. Protection depends on Apache AllowOverride; no other web server checked. |
| F2 | LEFT JOIN query plan (`313cecc`) | Source diff, temporary-table tests and live EXPLAIN checked. Existing foreign keys are required; live orphan count was zero. |
| F3/F4 | Retry 401; reject 400; allow requeue (`26a7493`) | Separate-port integration tests passed bad authentication, retry/recovery, invalid request and requeue. |
| F5/F6 | Strict SQL mode; validate date shape (`3816afe`) | Invalid text and NUL-date regression tests passed; HTTP NUL-date returned 400. |
| F7/F8 | Reject past extensions and trim holder names (`8cb8bc4`) | Asset regression tests passed. |
| F9 | Skip unused totals on CSV (`f15a3a6`) | Source inspected; HTTP posted CSV returned 50,000 rows, sum 25,024,500.00, 3,372,331 bytes. |
| F10 | Correct documentation (`954cf8b`) | README, API and database descriptions reviewed; prior contradictory statements removed. |

No additional confirmed defect was fixed during Phase C. The query rewrite preserves equivalent results while the current foreign keys and non-null constraints hold; a future schema change could invalidate that assumption. The independent verification did not reproduce every historical pre-fix defect.

## Benchmarks

| Measurement | Baseline | Claude optimized | Independent Phase C |
|---|---:|---:|---:|
| Posted totals + first page, median warm SQL | 504.9 ms | 55.6 ms | 108.793 ms |
| Posted page, median warm HTTP | 623.4 ms | 59.2 ms | not remeasured as a timed series |
| PHP peak allocated memory | 2,097,152 bytes | 2,097,152 bytes | 2,097,152 bytes |

Claude's comparison used nine alternating warm runs on the same 100,000 collections and 14,000 customers; see `docs/FINAL_BENCHMARKS.md`. Independent optimized-only run: warm-up 231.855 ms; 108.793, 118.072, 107.795 ms, median 108.793 ms. Count 50,000, total 25,024,500.00, page size 50. EXPLAIN starts with `collections` using `collections_date_id`; totals scan collections. PHP 8.6.1, MariaDB 10.4.11, local shared Windows server. The independent run is not a paired comparison; load and caching vary. No new index was added. Cold cache and workloads larger than 100,000 rows were not measured.

## Tests and limitations

- All PHP files linted. `tests/run.php`, `tests/reconcile.php`, `tests/assets.php`, and `tests/inventory.php` passed using temporary tables.
- `tests/sync.php` and `tests/sync-worker.php` passed from a temporary export, with only their local port changed from 18880 to 18883 and a test-mode server. They use the existing demo databases and leave fictional records. The number of due synchronization records was checked and was zero beforehand.
- Report and lookup returned HTTP 200; malformed date returned 400; CSV totals matched. Apache root-path protection checks are noted above.
- Initial test-server launch failed because its temporary path contained spaces; the working-directory form was corrected and both scripts then exited zero. An initial clean-config check similarly failed due to an unquoted temporary include path; rerun from the temporary working directory passed. An initial test loop path was malformed; corrected tests passed. An initial Apache URL used the wrong prefix and returned 404; the actual `/PRJ/Operations-Reconciliation-Engine` path gave the statuses above.
- Fresh `.env.example` parsing and a read-only connection to the existing demo database passed. A complete clean installation creating databases and reseeding was not repeated: the two dedicated databases already exist and setup deliberately refuses to overwrite them. No destructive reset was performed.
- True parallel remote inserts, concurrent inventory snapshots, cold cache and Apache access from another machine remain untested. Tests use hand-written temporary schemas and can drift from production schema. A sync test processes every due record. Bank review items lack a resolution command; late deposits do not automatically revisit them. Idempotency collation, late worker lease races and CSV export errors after headers remain review hypotheses, not verified defects. See `docs/CODE_REVIEW.md`.
- Before the Apache rule was added, the review observed that the local web server could expose the local `.env`; external access was not tested. Do not reuse the demo secret elsewhere. Verify web-server configuration and rotate the local demo secret if exposure is a concern.

## Setup and reproduction

> These steps describe Phase C and are kept as history. They leave out the later migrations and demo data. Use the Setup section of the README instead.

1. Install PHP 8.x with mysqli and curl and an existing local MySQL/MariaDB server. Copy `.env.example` to `.env`, configure local-only credentials and a random API secret of at least 32 characters. Never commit `.env`.
2. On a fresh environment only, `php bin/setup.php` creates the two named demo databases and applies the core schema. `php bin/seed.php` adds 10,000 collections and 14,000 customers. Setup refuses pre-existing databases; do not reset them.
3. Run `php bin/sync-schema.php`, `php bin/reconcile-schema.php`, `php bin/asset-schema.php` and `php bin/inventory-schema.php` for module tables. Serve only `php -S 127.0.0.1:8000 -t public`.
4. Run `php tests/run.php`, `php tests/reconcile.php`, `php tests/assets.php`, `php tests/inventory.php`. For sync tests use an isolated test-mode local server and understand they write synthetic records and process due queue entries; see README. `php bin/benchmark.php` reproduces the warm query measurement against the current dataset. `php bin/benchmark-seed.php` only extends the original seed when exactly 10,000 collections exist and stops at 100,000; check disk limits and existing rows first.

## Technical Summary

- **SQL indexes:** `bin/schema.sql` defines the date/ID ordering index and customer-name index. `report.php` binds filters and orders by date and ID. A LEFT JOIN permits the optimizer to start at the collection index under the enforced relationship constraints. The joins are added only when a query uses a branch or customer column. Totals still scan; deep offsets still cost work. `php bin/benchmark.php` prints plans and timings.
- **Lookup:** `public/lookup.php` performs an escaped, parameterized prefix search after three characters, with a 100-row limit and stable order. `public/index.php` debounces requests and discards stale responses. This avoids rendering 14,000 options at load time.
- **API idempotency:** `public/remote.php` authenticates a local request, stores a unique key and returns the same ID for identical retries; conflicting payloads return 409. `bin/sync.php` persists attempts and uses a bounded retry schedule, without a database transaction during HTTP. This is an outgoing demo, not an importer from a real external API.
- **Reconciliation:** `reconcile.php` streams a validated bank CSV, identifies imports by content hash and requires unique normalized reference, exact currency and decimal amount. Ambiguous, missing or mismatched entries stay in review. Transactions and a unique deposit link protect matching.
- **Scheduled jobs:** `php bin/sync.php run`, `php bin/reconcile.php run`, `php bin/assets.php expire`, and `php bin/inventory.php snapshot` are commands to schedule externally; no scheduler is installed. Asset expiry respects later assignments and inclusive UTC expiry. The first inventory snapshot of a UTC month records the state at execution time, not a reconstructed month-start state.

## History and publication

Current tracked paths and all 105 reachable historical blobs were checked for `.env`, local instruction and handover filenames, common dump/database suffixes, current demo credential values, and common private-key and token patterns. No matches were found in those checks. This is not a comprehensive secret scanner or a guarantee that all sensitive information was detected. Commit metadata contains an author name and email; the owner must decide whether that identity is suitable for publication. Owner contribution and identity have not been independently verified.

The owner must inspect the code, report, Git history, author metadata and AI attribution; review intended public content; select the destination repository; and explicitly approve publication. Only after that approval, check `git status`, confirm the desired remote and absence of an existing `v1.0-portfolio` tag, create that tag on the approved commit, then push the chosen branch and tag to the specified remote. Do not create a remote, tag or push before approval.

## Contribution attribution

Codex authored the initial AI-assisted implementation, baseline and Phase C verification/report. Claude Code performed the AI-assisted review, fixes and comparative benchmark. Owner supplied the project objectives and instructions; direct code contributions and professional claims have not been verified.

## Phase G independent release verification (2026-12-31)

Reviewed the Phase D–F diff from `a23caaa` through `c8ac45a`, Phase E findings E01–E10 and migrations 001–007; the Phase F backend diff changed only two explanatory strings in `queries.php`. Core PHP is unchanged in this phase. Prior sections retain their historical context: statements such as CLI-only writes or untested races describe Phase C, not the later implementation. Phase E fixed CSV formula text handling and streamed-error behavior, added reviewed reconciliation decisions, scoped jobs and actor audits, persistent login throttle, case-sensitive idempotency, stale-lease finalization and loopback lookup; relevant commits and evidence are in `docs/UI_BACKEND_REVIEW.md` and `docs/PHASE_E_VERIFICATION.md`. Phase F (`16a4ede`, `2534aa9`, `c8ac45a`) polished screens and recorded actual screenshots. No new confirmed code defect was identified in the Phase G checks.

PHP 8.6.1, MariaDB 10.4.11; 100,000 synthetic collections and 14,000 customers. PHP lint passed 60 files. All 17 scripts passed: `tests/run.php`, `csv.php`, `auth.php`, `lookup-access.php`, `reconcile.php`, `review.php`, `assets.php`, `inventory.php`, `jobs.php`, `sync.php`, `sync-lock.php`, `sync-lease.php`, `sync-parallel.php`, `snapshot-race.php`, `review-race.php`, `ui.php`, and `sync-worker.php`. Worker ran from a temporary copy on loopback port 18888 in test mode after confirming zero due records; it retained fictional rows. Concurrent tests used separate processes and retained fictional fixture rows and snapshot test tables. UI tests exercise authenticated actions and CSRF; the worker processes all due records and should not be run against unrelated queue entries.

All 11 screen routes and three representative local assets returned HTTP 200 on port 18881. Apache returned 403 for project `.env`, `.git/HEAD` and `tests/ui.php`, and 200 for `public/index.php`; rules depend on AllowOverride. Migration replay reported 001–007 already applied. Source inspection found only the configured loopback URL in application PHP/JS/CSS and no arbitrary command execution entry point. This is a scoped source scan, not a formal security audit. Test mode, read-only unauthenticated loopback access, local-only binding and reliance on server configuration remain important limits.

`php bin/benchmark.php` on the same 100,000-row dataset produced warm-up 169.556 ms and three warm runs 163.215, 149.586 and 171.823 ms (median **163.215 ms**), 50,000 posted rows, total 25,024,500.00 and peak allocated PHP memory 2,097,152 bytes. Page plan used `collections_date_id`; totals performed a table scan. Historical paired medians **504.9/55.6 ms** and independent **108.793 ms** remain historical results; current measurement is not a paired before/after comparison and shared system load varies. Cold cache, larger datasets, concurrency performance and network partitions were not measured.

Independent fresh installation was not run: the two hardcoded demo database names already exist, setup refuses existing databases, and additional databases require owner approval. Safe reproduction needs approval for two temporary names and their lifecycle, an isolated copy configured to permit only those names, free-space check, then setup, module schema commands, migrations, seeds and tests; no existing database should be dropped. Upgrade evidence is migration replay on the existing databases, not proof of a clean install. Disk free at verification: C: 18,254,749,696 bytes; D: 25,181,532,160 bytes; DB data directory is on D:. No other databases were intentionally accessed. Fictional seeded data and test fixtures are retained.

An independent interactive browser was unavailable in this session. Source for the mobile menu and the existing 390-pixel screenshot were inspected, but mobile interaction, live visual layout, other browsers, screen readers and GitHub rendering were not independently verified in Phase G. Phase F browser claims remain its own recorded evidence. Owner visual review is required. See `docs/DEMO_WALKTHROUGH.md` and `docs/OWNER_INTERVIEW_GUIDE.md`.

Before publication the owner must review the UI and code, attribution, public content and Git author name/email, choose the destination and explicitly approve publishing. No remote, push or release tag was created in Phase G. Existing baseline and optimized tags remain in place.

Selected publication scan: 304 reachable historical blobs checked for current demo credential values and common token/private-key patterns; zero matches. Reachable path names contained no ignored instruction/handover, `.env`, database or dump names in the selected patterns. Tracked text scan found no selected employer/path/private-key indicators; eight PNGs had no searched text/EXIF metadata markers. These limited checks do not guarantee absence of other secrets, personal metadata or sensitive content. Commit author identity is present in Git metadata and needs owner review.

## Phase H pre-publication audit (2027-01-01)

AI-assisted audit and corrections by Claude Code, which also wrote part of this project. Statements in earlier sections that a fresh installation was not tested, or that refer to an owner interview guide in `docs/`, describe the state at that time. The guide is a private note and is no longer part of the current tree.

**Installation.** The README steps were run from empty databases on two private, temporary servers, without touching the existing demo databases.

- MariaDB 12.3.4: passed.
- MySQL 9.7.4: failed at first. `row_number` is a reserved word there and was not quoted, so `reconcile-schema.php`, `migrate.php` and `demo-seed.php` stopped. The column is now quoted, and the installation passes.

**Tests.** All 17 scripts pass on both servers. Two corrections were needed for MySQL: `EXPLAIN` now requests the traditional format, and the check that totals read only `collections` applies to MariaDB only. MySQL keeps the two unused joins in its plan. One run of `tests/jobs.php` failed while other scripts ran at the same time, because they share the reconciliation lock; it passed alone.

**Benchmark.** `php bin/benchmark.php`, three alternating rounds of three warm runs, 100,000 collections, PHP 8.6.1:

| Server | Baseline median ms (range) | Current median ms (range) |
|---|---:|---:|
| MariaDB 12.3.4 | 533.0 (489.5-909.7) | 46.6 (39.4-82.4) |
| MySQL 9.7.4 | 188.3 (177.9-280.2) | 186.4 (171.6-272.8) |

The improvement from the join change therefore applies to MariaDB. It made no measurable difference on this MySQL server. The cause was not investigated in this phase; see the section on conditional joins below.

**Publication scan.** No credential, key, employer name or private path was found in the patch text of all 43 commits by pattern search. This does not prove that nothing sensitive exists. Owner review and approval remain pending.

## Git history privacy rewrite (2027-01-01)

At the owner's request, Claude Code rewrote the Git history while the repository was private.

- **Email:** the owner's personal email address in author, committer and tagger fields was replaced with a GitHub noreply address.
- **Private note:** `docs/OWNER_INTERVIEW_GUIDE.md` was removed from every commit. Some earlier entries still mention it by name.
- **Commit references:** rewriting changes every commit hash, so hashes quoted in the documents were updated to the matching rewritten commits.

Author names, dates, commit messages and commit order were kept. A commit-by-commit comparison of the 46 original and rewritten commits found no other differences in the files. The tags `v0.1-baseline` and `v0.2-optimized` mark the same versions as before. The development history, AI attribution, benchmark results and rejected approaches were not removed.

Statements in earlier sections that commit metadata contains a personal email, or that no remote or push exists, describe the state at that time.

## Source code ownership declaration

The owner declares: "I confirm that no proprietary source code was copied from my employer's projects into this portfolio. The portfolio is a standalone demonstration using synthetic data and general business workflows inspired by my professional experience."

This is the owner's own statement. A limited similarity check by Claude Code found no copied application code, but it was not a formal intellectual property audit and does not independently prove the statement.

## Conditional joins (2027-01-02)

Claude Code investigated why the first optimization helped MariaDB but not MySQL, and the owner approved the resulting change (`639b5a5`).

- **Cause:** the totals joined two tables without using them. MariaDB drops such outer joins; MySQL 9.7.4 performed 100,000 unnecessary lookups.
- **Change:** `report.php` joins branches and customers only when the query uses them. No index and no engine-specific code was added.
- **Result, one session, totals median:** MySQL 183.4 to 43.8 ms, MariaDB 38.5 to 35.9 ms. The first page stayed at 1 to 2 ms.
- **Checks:** identical results for 81 filter combinations, and all 17 test scripts passed on MySQL 9.7.4 and MariaDB 12.3.4. PHP syntax checks passed for 60 files on PHP 8.1.34 and 8.6.1.

The earlier MariaDB baselines of 504.9 and 533.0 ms probably used a poor plan caused by wrong index statistics. This is an inference, because the original server state cannot be reproduced. Those results stay unchanged as historical records and must not be combined with the new ones. Details: [DATABASE_OPTIMIZER_COMPARISON.md](DATABASE_OPTIMIZER_COMPARISON.md).

The tags `v0.1-baseline` and `v0.2-optimized` were not moved, so neither contains this change. The owner's own code review is still pending.
