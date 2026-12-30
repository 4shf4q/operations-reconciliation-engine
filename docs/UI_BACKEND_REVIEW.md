# Phase E independent UI and backend review

Reviewed Phase D commit 0727ebd against a23caaa before Phase E implementation changes. This report records the starting evidence; append follow-up results rather than rewriting findings. PHP 8.6.1 CLI with mysqli and curl; MariaDB 10.4.11; only portfolio_ops_demo and portfolio_ops_remote_demo inspected; data directory on D:. The collection table contains 100,000 rows. Free space at inspection: C: 18,721,095,680 bytes and D: 25,187,287,040 bytes. No clean database was created.

## Confirmed gaps from code inspection

| ID | Severity | Location and evidence | Impact and verification plan |
|---|---|---|---|
| E01 | High | `public/collections.php` passes branch and customer strings directly to `fputcsv`. CSV quoting does not neutralize a spreadsheet formula. | An untrusted text value beginning with a formula trigger can be interpreted as a formula by a spreadsheet. Neutralize formula-leading text only; preserve numeric amounts. Add focused export tests. |
| E02 | Medium | `public/collections.php` loops on `mysqli_stmt::fetch()` as a truth value and writes a generic error into the same output on exceptions. | A fetch failure can look like end-of-file or an error can corrupt a partly streamed CSV. Distinguish false from null, log sanitized failures, do not append an HTML message after streaming starts, and document that already-sent bytes cannot be recalled. |
| E03 | High | `reconcile.php` processes only pending entries; `public/reconciliation.php` explicitly says review entries cannot be resolved. Audit schema has no actor or reason. | Late deposits and review cases cannot be resolved or dismissed with an accountable decision. Implement locked, exact, ambiguity-safe decisions, reasons and actor audit; test duplicates, rollback, races and rechecks. |
| E04 | Medium | `tests/ui.php` invokes the same matching action as the UI, and that action processes every pending bank row. | Tests can change unrelated demo records. Isolate test fixtures or explicitly prevent a run against pre-existing pending rows. |
| E05 | Medium | `auth.php` limits wrong logins only with a 500 ms delay and read-only screens are loopback-only rather than authenticated. | Local attempts are not persistently rate limited; document read access scope and introduce bounded login attempts without weakening session and CSRF controls. |
| E06 | Medium | Asset, inventory and jobs screens state actions/history are CLI-only; `asset_audit` has no actor and there is no persistent job-run table. | Phase E required controls and job history are missing. Add bounded allowlisted actions, audited attribution and job concurrency protection. |
| E07 | Medium | `bin/setup.php` refuses existing databases and separate schema scripts use CREATE TABLE IF NOT EXISTS without versioned migrations. | Fresh install is non-destructive but existing installations cannot be upgraded reproducibly. Add versioned migrations and test upgrade against the existing dedicated databases. A clean install with other database names requires owner approval and must not be silently substituted. |

## Hypotheses requiring reproduction

- Idempotency keys use a case-insensitive collation and may collide across case variants.
- A worker that resumes after its two-minute lease could overwrite a later attempt's result.
- Concurrent remote inserts and concurrent snapshot creation need real parallel local tests; the earlier review did not prove these.
- CSV or upload failures may leak internal error details through untested branches. Review and reproduce before claiming a defect.

## Existing protections and review scope

Browser actions are dispatched by an allowlist and require sign-in and a session CSRF token; session IDs are regenerated on sign-in. Local read screens are intentionally accessible without sign-in and remain limited to loopback by `guardRequest`; this is a demo access choice, not proof of protection on an incorrectly configured reverse proxy. Apache root deny and public allow depend on AllowOverride. Security and concurrency checks continue during Phase E; untested areas are not marked passed. No code or database writes were made before this review record.

## E01/E02 follow-up

Implemented csv.php text neutralization, explicit fetch/write error handling, and no error message appended after streaming starts. php tests/csv.php passed formula-trigger, ordinary text, numeric amount and simulated failed-fetch checks. Local HTTP posted export returned 50,000 rows, total 25,024,500, 3,372,331 bytes. An error after bytes are sent cannot change the earlier HTTP status or retract the partial file; sanitized error logging records it.

## E03/E04 follow-up

Migration 001_review_decisions and authenticated POST/CSRF review controls added; actor and reason are stored without modifying imported fields. Exact uniqueness is checked again while locked. php tests/review.php passed mismatches, ambiguity, duplicate submission, dismissal, late recheck and rollback checks. php tests/review-race.php launched two processes: one verification, one rejection, one audit; its fictional fixture remains. php tests/ui.php passed its signed-in decision, CSRF, duplicate submission and existing UI checks. The UI test now refuses to start with pre-existing pending bank rows; a concurrent external importer after that check remains an isolation limitation.

## E06 partial follow-up

Added migrations 002/003, bounded asset-expiry and inventory-snapshot jobs with concurrency guard and run history, signed-in asset assignment and inventory item controls with actor audit. php tests/jobs.php passed isolated success/failure/repeat and lock checks; assets and inventory tests passed; php tests/ui.php passed new CSRF/actor checks. Sync and matching job histories, login rate limiting, additional concurrency tests, migration completeness and final validation remain pending. A stopped process may leave a running job row.

## Confirmed idempotency collation finding (before fix)

E08, medium: information_schema reports utf8mb4_unicode_ci for remote received_records.idempotency_key. On an isolated temporary table with the same collation, inserting DemoCase followed by democase returned duplicate-key error 1062. Distinct case-sensitive idempotency keys can therefore collide. The local sync_records and remote received_records contain 44 and 54 rows respectively. Plan: change only the two idempotency key columns to a binary collation with an idempotent migration, then test case variants and duplicate/conflicting payload behavior; do not alter existing keys.

## E05/E08 follow-up

Migration 004 and auth.php add a transactional shared five-attempt, one-minute login throttle. php tests/auth.php passed lockout and recovery using a temporary table; php tests/ui.php passed existing login/session/CSRF checks. Migration 005 changed only idempotency key collations in both demo databases; php tests/sync.php passed authentication, duplicate, conflict and distinct-case keys against the local simulator. Both migrations reran as already applied. Local read screens remain intentionally accessible without sign-in.

## Confirmed stale-worker update vulnerability (before fix)

E09, high: bin/sync.php claims a record but final UPDATE statements identify it only by id. A controlled single-process SQL interleaving on one retained synthetic fixture simulated an expired first lease, second claim, second success, then late first failure; final state became failed with remote_id 123 and attempts 2. This reproduces the SQL overwrite, not a real timed multi-process HTTP race. Plan: bind finalization to the exact claimed attempt generation under transaction, reject stale finalizations and test an actual concurrent process interleaving.

## E09 follow-up

Sync finalization now locks the local record and accepts only the current attempt ID and captured generation; a stale result is marked superseded. The claimed record is read before the claim transaction ends. php tests/sync-lease.php coordinated two local processes and preserved the newer success against a late stale rejection; its synthetic fixture remains. The timeout, malformed response, unauthorized and requeue worker regression passed on temporary port 18884 with zero due records beforehand. This is a controlled interleaving, not a network partition or full lease-duration wait.

## Parallel remote duplicate test

php tests/sync-parallel.php started two separate loopback PHP server processes and sent the same fictional request concurrently via curl_multi. Both returned the same ID and the remote demo database contained exactly one matching row. The fictional fixture was retained. This does not simulate multiple machines or arbitrary network partitions.

## E2/E3 further follow-up

Versioned migrations 006/007 add HTTP status and actor audit for sync actions/imports. Bounded bank matching and sync worker runs now have persistent job history; sync uses a local file lock and holds no database lock over HTTP. Asset expiry and inventory snapshot CLI commands route through tracked jobs. The browser can match one selected import, and tests/ui.php inserts a second pending synthetic import and verifies it is unchanged. Two concurrent snapshot workers using separate uniquely named synthetic tables produced one capture, one duplicate and four count rows; tables were retained. The earlier UI-test pre-existing-pending guard was replaced by import-scoped matching. Local demo API secret was rotated without recording its value and sync API checks passed. Asset and CSV date parser inputs now reject malformed date shapes.

## Confirmed lookup access gap (before fix)

E10, high when the server is misbound: public/lookup.php did not check REMOTE_ADDR, unlike UI pages and the remote API. A local CLI harness set REMOTE_ADDR to the documentation-only non-loopback address 203.0.113.9 and queried a fictional customer; the endpoint returned customer data. This did not probe another computer. Apache Require local and the prescribed loopback bind are additional protections but do not make this endpoint enforce its own local-only rule. Plan: reject non-loopback clients before lookup and test both rejection and ordinary local lookup.

## E10 follow-up

public/lookup.php now rejects addresses other than 127.0.0.1 and ::1 and rejects invalid UTF-8. php tests/lookup-access.php passed a simulated non-loopback rejection and local lookup; actual loopback HTTP lookup returned 200 and invalid UTF-8 returned 400. No other machine was probed.

Browser bank matching was further reduced from 3,000 to 100 records to keep interactive requests bounded; CLI matching remains at 3,000. Sync's limit now includes exhausted records as well as new claims. Matching limit and worker regressions passed.
