# Development log

Initial environment inspection: PHP 8.6.1 CLI, mysqli and curl present; local MariaDB 10.4.11 accessible. No database writes performed.

Added config.php, public/index.php and tests/run.php. The config restricts database connections to the two named demo databases. Setup and schema are not yet implemented.

Added draft schema, database creation script and synthetic seed script. These are not ready to run: schema application and resource limits require completion. Verified both database names were absent; no database writes.

T0: applied bin/schema.sql through bin/setup.php to the two newly created dedicated databases. php bin/seed.php inserted 10 branches, 14,000 customers and 10,000 collections; data is deterministic. Existing data is never reset. Seed checks database-drive free space after each batch.

T1: added report.php and public report/lookup with prepared filters, bounded pagination, streamed CSV and debounced lookup. Added temporary-table tests and initial local measurements. Enforced local database host.

T2: added sync schema, local-only authenticated simulator, CLI enqueue and bounded retry worker. Attempts are persisted before HTTP; results and local state are transactional. Test-only failures require DEMO_TEST_MODE. Initial secret generation used an unsupported PowerShell API and failed; corrected with BitConverter and generated a local secret without logging it.

T3: added streamed fictional CSV import, normalized reference matching, exact currency and amount checks, review status and transactional audit. Repeat runs skip processed entries. No fuzzy verification.

T4: added CLI asset transfers, version-aware expiry, manual return, reassignment, and transactional audit.

T5: added current-state monthly inventory snapshots, immutable repeats and CLI report; documented late-capture semantics.

T6: added bounded benchmark seed and benchmark scripts plus automated synchronization recovery tests. Measured warm SQL and HTTP timings and project/database file sizes. Cold cache was not forced on the shared local server.

Baseline tag check initially reported an existing tag due to a PowerShell null-versus-empty comparison. A subsequent explicit tag count was zero; no existing tag was moved.

Review phase (Claude Code): reproduced the baseline, recorded findings in CODE_REVIEW.md before changing code, then fixed F1-F10 in separate commits. Changed config.php, report.php, assets.php, public/index.php, bin/sync.php, bin/benchmark.php and the tests; added two .htaccess files. bin/benchmark.php now takes its EXPLAIN from the report query itself, so the two cannot drift apart. A covering index was tested on a temporary table and rejected because it was slower.

Phase C: verified Claude changes and Apache access rules, reran tests and recorded independent optimized benchmark observations. No implementation correction made. History scan was limited to stated patterns and current credential values; owner must inspect author metadata and approve any publication.

Phase D (Claude Code), from commit a23caaa: added ten module screens, sign-in, a shared layout, local CSS, SVG icons and charts. Bootstrap and Chart.js were not available locally and were not downloaded. The enqueue, requeue and reconciliation lock code moved from bin/ into shared functions. Business rules, report SQL and tables are unchanged. The new CSV route first sent only the header row, because the database connection was released before the rows were read; tests/ui.php found this before the commit, and it is fixed. Commits 376fa73 to 1be831c.

Phase E: inspected Phase D code and recorded initial confirmed gaps and hypotheses in docs/UI_BACKEND_REVIEW.md before implementation.

Phase E E01/E02: added csv.php, tests/csv.php and changed public/collections.php to neutralize dangerous text and handle fetch/write failures. Partial downloads remain possible if a failure occurs after streaming starts.

Phase E E03: added non-destructive migration 001_review_decisions, locked review verification/dismissal, bounded late-deposit recheck, actor/reason audit and signed-in UI. E04: UI test refuses to start with existing pending bank rows.

Phase E E2 partial: added migrations 002/003, jobs.php and bin/jobs.php, bounded job history/UI, signed-in asset changes with actor audit and audited inventory creation/snapshot controls. Existing CLI sync/matching jobs are not yet covered by the new job history.

Phase E E05/E08: added persistent login rate limiting and case-sensitive idempotency key collations after reproducing the collision. No other database was used.

Phase E E09: moved sync claim data capture inside its transaction and guarded finalization by row status, generation and latest attempt ID. Stale attempt audit becomes superseded. No DB locks are held during HTTP.

Phase E: added actual parallel local API duplicate-insert test; no live API or extra database used.

Phase E E2/E3: added tracked bounded CLI sync and bank matching, selected-import matching, actor audit, HTTP status, concurrent snapshot and sync-lock tests, malformed-date validation and local API secret rotation. CLI sync uses a filesystem guard rather than a database lock during HTTP. Interrupted runs can leave a running history entry.

Phase E E10: restricted lookup endpoint to loopback and validated UTF-8 after reproducing non-loopback access in a CLI harness.

Phase E: limited browser matching to 100 while retaining 3,000 for CLI. Sync processes at most 100 records total, counting expired exhausted attempts as well as new claims.

Phase E final: recorded verification and limitations. A credential-scan variable collided with PowerShell's automatic variable and a commit command had a variable-colon parser error; both were corrected and rerun without printing secrets. No reset, new database, remote or push.

Phase F (Claude Code), from commit 18bd143: polished the screens after Phase E. Changes are limited to markup, text, CSS, one script for conditional form fields and one icon file. In queries.php only two explanation texts are shorter. Business rules, validation, sign-in, form tokens and tables are unchanged. No backend defect was found. The README was reorganized and three outdated Phase D screenshots were replaced; they remain in Git history. Details: UI_AUDIT.md.

Phase G: Reviewed the changes from a23caaa through c8ac45a, reran regression and local HTTP checks, reviewed migration replay and prepared owner-facing walkthrough, interview guide and appended technical evidence. A browser could not be connected in this session. No application-code fix was made. Clean installation needs separately approved isolated databases. Existing synthetic test fixtures are retained; no reset or publication performed.

Phase G publication scan: 304 reachable blobs, selected credential values/token patterns and private filenames yielded zero matches; selected employer/path indicators and PNG text/EXIF markers yielded none. Scope-limited scan; author metadata and intended public content still need owner review.

Phase H (Claude Code): quoted the reserved column name `row_number`, requested the traditional `EXPLAIN` format and limited one plan check to MariaDB. Business rules, report SQL and table structure are unchanged, so existing installations need no migration. Extended `.gitignore` and removed the private interview guide from the tracked files.

Privacy rewrite (Claude Code), 2027-01-01: replaced the personal email in commit and tag metadata with a GitHub noreply address, removed the private interview guide from all commits and updated quoted commit hashes. Application code, messages, names, dates and order are unchanged. Details: FINAL_TECHNICAL_REPORT.md.

Conditional joins (Claude Code), 2027-01-02: investigated the MySQL and MariaDB plans, then changed reportStatement() to join branches and customers only when used (639b5a5). Extended tests/run.php. No schema or index change. Details: DATABASE_OPTIMIZER_COMPARISON.md.
