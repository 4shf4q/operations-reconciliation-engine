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

1. Install PHP 8.x with mysqli and curl and an existing local MySQL/MariaDB server. Copy `.env.example` to `.env`, configure local-only credentials and a random API secret of at least 32 characters. Never commit `.env`.
2. On a fresh environment only, `php bin/setup.php` creates the two named demo databases and applies the core schema. `php bin/seed.php` adds 10,000 collections and 14,000 customers. Setup refuses pre-existing databases; do not reset them.
3. Run `php bin/sync-schema.php`, `php bin/reconcile-schema.php`, `php bin/asset-schema.php` and `php bin/inventory-schema.php` for module tables. Serve only `php -S 127.0.0.1:8000 -t public`.
4. Run `php tests/run.php`, `php tests/reconcile.php`, `php tests/assets.php`, `php tests/inventory.php`. For sync tests use an isolated test-mode local server and understand they write synthetic records and process due queue entries; see README. `php bin/benchmark.php` reproduces the warm query measurement against the current dataset. `php bin/benchmark-seed.php` only extends the original seed when exactly 10,000 collections exist and stops at 100,000; check disk limits and existing rows first.

## Owner interview briefing

- **SQL indexes:** `bin/schema.sql` defines the date/ID ordering index and customer-name index. `report.php` binds filters and orders by date and ID. A LEFT JOIN permits the optimizer to start at the collection index under the enforced relationship constraints. Totals still scan; deep offsets still cost work. `php bin/benchmark.php` prints plans and timings.
- **Lookup:** `public/lookup.php` performs an escaped, parameterized prefix search after three characters, with a 100-row limit and stable order. `public/index.php` debounces requests and discards stale responses. This avoids rendering 14,000 options at load time.
- **API idempotency:** `public/remote.php` authenticates a local request, stores a unique key and returns the same ID for identical retries; conflicting payloads return 409. `bin/sync.php` persists attempts and uses a bounded retry schedule, without a database transaction during HTTP. This is an outgoing demo, not an importer from a real external API.
- **Reconciliation:** `reconcile.php` streams a validated bank CSV, identifies imports by content hash and requires unique normalized reference, exact currency and decimal amount. Ambiguous, missing or mismatched entries stay in review. Transactions and a unique deposit link protect matching.
- **Scheduled jobs:** `php bin/sync.php run`, `php bin/reconcile.php run`, `php bin/assets.php expire`, and `php bin/inventory.php snapshot` are commands to schedule externally; no scheduler is installed. Asset expiry respects later assignments and inclusive UTC expiry. The first inventory snapshot of a UTC month records the state at execution time, not a reconstructed month-start state.

## History and publication

Current tracked paths and all 105 reachable historical blobs were checked for `.env`, local instruction and handover filenames, common dump/database suffixes, current demo credential values, and common private-key and token patterns. No matches were found in those checks. This is not a comprehensive secret scanner or a guarantee that all sensitive information was detected. Commit metadata contains an author name and email; the owner must decide whether that identity is suitable for publication. Owner contribution and identity have not been independently verified.

The owner must inspect the code, report, Git history, author metadata and AI attribution; review intended public content; select the destination repository; and explicitly approve publication. Only after that approval, check `git status`, confirm the desired remote and absence of an existing `v1.0-portfolio` tag, create that tag on the approved commit, then push the chosen branch and tag to the specified remote. Do not create a remote, tag or push before approval.

## Contribution attribution

Codex authored the initial AI-assisted implementation, baseline and Phase C verification/report. Claude Code performed the AI-assisted review, fixes and comparative benchmark. Owner supplied the project objectives and instructions; direct code contributions and professional claims have not been verified.
