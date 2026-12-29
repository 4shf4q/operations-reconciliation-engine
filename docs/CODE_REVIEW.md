# Independent code review

Reviewer: Claude Code (AI-assisted review, not an owner review). Date: 2026-12-30. Reviewed commit: `fb6d574` (`v0.1-baseline`), clean working tree. This report was written and committed before any implementation change. Later status is appended at the end; the findings themselves are not rewritten.

Environment: Windows, PHP 8.6.1 CLI, MariaDB 10.4.11 (16 MB InnoDB buffer pool, shared local server), 100,000 collections, 14,000 customers. Destructive or schema experiments used temporary tables only.

## Baseline reproduction

- PHP lint: all files pass.
- `tests/run.php`, `reconcile.php`, `assets.php`, `inventory.php` and `sync.php`: all exit 0. `tests/sync-worker.php` was not rerun before this report; it is part of the regression run after the fixes.
- `php bin/benchmark.php`: same 50 rows, count 50,000 and total 25,024,500.00 as the recorded baseline, and the same table order. Warm runs were 1551, 1897 and 1629 ms against 534-550 ms recorded in BASELINE_BENCHMARKS.md. The same two queries took about 509 ms together in the alternating run used for F2, so machine load moves this number a lot. Before/after comparisons must therefore be taken alternately in one run.

## Confirmed defects

### F1 - High - Project files are served by a web server that covers the parent folder
- Where: repository root (no access rules); `bin/benchmark.php` and all `tests/*.php` (no CLI check).
- Evidence: with the project inside a WAMP `www` folder, Apache on port 8081 returned 200 for `/.env` (201 bytes, the full file), `/.git/HEAD` and `/tests/run.php`, which executed.
- Expected: only `public/` is reachable, as with the documented `php -S ... -t public`.
- Impact: database credentials and the API secret are readable over HTTP, and any web page open in a local browser can trigger the test scripts, two of which write records. Apache is set to `Require local`; access from another machine was not tested.
- Correction: deny the root through `.htaccess`, allow `public/` locally, and add the CLI check to the seven scripts that lack it.
- Verify: status codes for the same URLs; report and lookup still work.

### F2 - High (performance) - Report joins make the database read and sort every matching row
- Where: `report.php`, `reportStatement()`.
- Evidence: with inner joins the optimizer starts from `branches`, reads collections through `branch_id`, then uses a temporary table and filesort to return 50 rows. `collections_date_id`, which already has the required order, is not used. Totals also join two tables they do not need.
- Both foreign keys are NOT NULL and enforced, and an orphan check returned 0, so a LEFT JOIN returns the same rows. It lets the optimizer start from `collections` and drop unused joins from the totals. Median of 5 alternating runs, results compared by hash and identical:

| Case | Query | Inner join ms | Left join ms |
|---|---|---:|---:|
| posted, page 1 | totals | 196.30 | 42.88 |
| posted, page 1 | page | 312.46 | 0.97 |
| posted, page 1000 | page | 446.81 | 133.90 |
| no filter, page 1 | totals | 226.49 | 34.79 |
| no filter, page 1 | page | 424.54 | 0.77 |
| one month, page 1 | totals | 46.62 | 8.83 |
| one month, page 1 | page | 54.49 | 0.82 |

- Correction: change the two joins to LEFT JOIN. No new index.
- Verify: existing report tests, a plan regression test, `bin/benchmark.php`, export totals.

### F3 - Medium - A wrong API secret permanently fails every due record
- Where: `bin/sync.php`, result classification (401 treated as `rejected`).
- Evidence: three queued records were sent with a wrong client secret. All became `failed` after one attempt. After the secret was corrected, the next run did not pick them up.
- Expected: a configuration fault should be recoverable. There is also no command to requeue a failed record, so a remote outage longer than the retry schedule (about 8 minutes) needs manual SQL.
- Impact: up to 100 records per run stop synchronizing.
- Correction: treat 401 as retryable and add `php bin/sync.php requeue REF` for failed records. The idempotency key makes a resend safe.
- Verify: automated worker test for 401, recovery and requeue.

### F4 - Low - A permanently invalid request is retried
- Where: `bin/sync.php`, same classification.
- Evidence: a 4,000-byte payload of control characters passes the local limit but becomes 24,253 bytes of JSON, above the remote limit of 16,384. The remote returns 400 and the worker schedules another retry.
- Impact: five useless attempts before the record is marked failed.
- Correction: treat 400 as `rejected`, like 409.
- Verify: worker test.

### F5 - Medium - Invalid data is altered silently when the server is not in strict mode
- Where: `config.php`, `database()`; the session inherits the server `sql_mode`, which here has no strict flag.
- Evidence: a temporary table accepted invalid UTF-8 (byte replaced by `?`), an over-long string (cut) and the date `2024-02-30` (stored as `0000-00-00`), without an error.
- Impact: PHP checks cover length and dates, but text encoding is not checked for sync payloads, asset names and holders, so those can be stored changed. Behaviour also differs between machines.
- Correction: set a strict `sql_mode` for each connection.
- Verify: regression test for rejected invalid text; all module tests.

### F6 - Low - A NUL byte in a report date returns 500 instead of 400
- Where: `report.php`, `reportFilters()`.
- Evidence: `?from=2024-01-01%00` returns 500, because the PHP date parser throws `ValueError`, not the handled exception.
- Correction: check the `YYYY-MM-DD` shape before parsing. Verify with a filter test.

### F7 - Low - A transfer can be "extended" to a date that has already passed
- Where: `assets.php`, `extend`.
- Evidence: a transfer that expired on 2024-01-02 was extended to 2024-01-05 on 2024-01-10. It was accepted and audited, but the next expiry run ends it.
- Correction: reject an expiry earlier than today. Verify with an asset test.

### F8 - Low - Holder names are stored with surrounding spaces
- Where: `assets.php`, `transfer` and `assign`; `create` trims.
- Evidence: `"  Temp  "` was stored unchanged. The same person can appear as two holders.
- Correction: trim before storing. Verify with an asset test.

### F9 - Low - CSV export runs a totals query it does not use
- Where: `public/index.php`; totals are computed before the export branch.
- Impact: one extra scan for each export (196 ms on the posted filter at baseline).
- Correction: compute totals after the export branch. Verify export row count and total.

### F10 - Low - Contradictory documentation
- `docs/API_DOCUMENTATION.md` opens with "No endpoints have been implemented" and then documents two. `README.md` says features remain under development. `docs/DATABASE.md` says the remote database is only reserved. Correct the wording.

## Improvement opportunities, not planned

- **Covering index** `(status, business_date, id, method, amount)`: tested on a temporary copy and rejected. Posted totals rose from 45 to 428 ms, and inserting 10,000 rows took 408 ms instead of 254 ms.
- **Deep pages**: page 1000 still reads and sorts (134 ms after F2). Acceptable at this size; keyset paging would be the next step for much larger data.
- **Late deposits**: a bank entry processed before its deposit exists goes to `review` and stays there. This is the documented conservative behaviour, but there is no command to resolve review items.
- **CSV import** rejects a UTF-8 BOM and a trailing blank line. Strict and safe, but inconvenient.
- **Queue indexes**: `sync_records` and `bank_entries` have no index on `status`. The tables are almost empty here, so no benefit was measured.
- **Test tables** are written by hand in the tests and can drift from the real schema (foreign keys and some columns are missing).
- `tests/sync-worker.php` processes every due record in the demo database, not only its own.

## Unverified hypotheses

- Idempotency keys and references use a case-insensitive collation, so keys that differ only in case would collide. Read from the schema, not reproduced.
- An error in the middle of a CSV export would append the error text to a partly sent file. Read from the code, not reproduced.
- A worker paused for longer than its two-minute lease could write a late result over another worker's result. The five-second HTTP timeout makes this unlikely.

## Areas checked without a finding

- **SQL injection, XSS, CSRF**: values are bound, output is escaped, the lookup uses `textContent`, and no browser request changes state. Injection and script input returned 400.
- **Pagination**: ordering is unique by date and id; page bounds are enforced (`0`, `1e3` and an array return 400).
- **CSV**: rows are streamed. The posted export gave 50,000 rows and 25,024,500.00, equal to the totals query.
- **Lookup**: covering index range scan, limit 100, wildcard characters escaped, debounce and stale-response guard present.
- **Idempotency**: insert first, then compare the payload hash; the retry after a remote commit returns the same id.
- **Concurrent workers**: two workers started together on 12 records produced exactly 12 attempts and 12 remote ids. The PHP development server may handle requests one at a time, so parallel remote inserts were not proven.
- **Reconciliation**: exact decimal comparison, one deposit for one entry enforced by a unique key, row locks, transactional audit and a process lock.
- **Inventory**: the unique month key makes repeats safe. Concurrent snapshots were not executed, because that would create a permanent snapshot in the demo database.
- **Secrets**: no secret in tracked files or Git history, only the placeholder in `.env.example`.

The review left synthetic records in the demo databases (references `review_probe1`, `conc_*`, `auth_*`, `big_*`).

## Follow-up status (appended after the fixes)

| Finding | Status | Commit |
|---|---|---|
| F1 | Fixed | `819f268` |
| F2 | Fixed | `313cecc` |
| F3, F4 | Fixed | `26a7493` |
| F5, F6 | Fixed | `3816afe` |
| F7, F8 | Fixed | `8cb8bc4` |
| F9 | Fixed | `f15a3a6` |
| F10 | Fixed | documentation commit that adds this section |

The improvement opportunities and unverified hypotheses above remain open. The failed `auth_*` records from the review were recovered with the new `requeue` command. `big_*` stays failed on purpose, because its payload exceeds the remote limit.
