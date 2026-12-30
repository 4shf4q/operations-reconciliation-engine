# Operations & Reconciliation Engine

An AI-assisted independent portfolio project using synthetic data. It is not historical production code.

Requirements: PHP 8.1 or later with mysqli, curl and mbstring, local MySQL or MariaDB. Copy .env.example to .env and configure local credentials. Database setup creates only portfolio_ops_demo and portfolio_ops_remote_demo and refuses existing databases; do not use it to reset data.

Run `php bin/setup.php`, then `php bin/seed.php` for 10,000 collections and 14,000 customers. The seed refuses nonempty tables. If interrupted, inspect existing data manually; it does not reset partial data. Run `php tests/run.php` and `php -S 127.0.0.1:8000 -t public` for the report page. Task status is in TASKS.md.

Serve only the public directory. If the project sits inside an Apache document root, the included .htaccess files block everything except public/, provided AllowOverride permits them. Other web servers need an equivalent rule.

Screens: overview, collections with CSV export and customer lookup, customers, API synchronization, bank reconciliation, assets, inventory, scheduled jobs, system health and technical evidence. The interface is plain PHP with local CSS, JavaScript and SVG; it loads nothing from other servers. See docs/UI_AUDIT.md for routes, screenshots and deferred controls.

![Overview screen](docs/screenshots/overview-1440.png)

For a small synthetic data set in the bank, asset and inventory screens, run `php bin/demo-seed.php` after the module schema commands below. It refuses to run if those tables already contain data.

Reading needs no sign-in, and only this computer is allowed. To enable the browser actions (queue or requeue a record, import a bank CSV, run matching), run `php bin/create-login.php NAME` and add the two printed lines to .env.

Synchronization: configure a random local API_SECRET of at least 32 characters in .env, run `php bin/sync-schema.php`, start `php -S 127.0.0.1:18880 -t public`, then queue with `php bin/sync.php enqueue REF KEY PAYLOAD` and send due records with `php bin/sync.php run`. After fixing the cause of a failure, `php bin/sync.php requeue REF` makes a failed record due again. Schedule the worker externally if desired. Run `php tests/sync.php` while the local server is running. `php tests/sync-worker.php` needs the server started with the environment variable DEMO_TEST_MODE=1 and processes every due record. Tests create synthetic records which remain in the demo databases. `php tests/ui.php` starts its own temporary server, tests all screens and actions, and removes the rows it adds. It also processes any pending bank rows, so do not run it while the sync worker is running.

Reconciliation: run `php bin/reconcile-schema.php`, add a fictional deposit using `php bin/reconcile.php deposit REF USD 10.00`, import a CSV using `php bin/reconcile.php import path/to/file.csv`, then run `php bin/reconcile.php run`. CSV columns are `date,reference,currency,amount`; dates use YYYY-MM-DD and amounts have two decimal places. Only exact unique reference, currency and amount matches are verified. Unmatched or ambiguous entries become review items. Run `php tests/reconcile.php` for isolated tests.

Assets: run php bin/asset-schema.php and php bin/assets.php for CLI usage. Transfers start on the current UTC date; expiry is inclusive, so the expiry job restores the holder on the next UTC day. Permanent reassignment supersedes an active transfer. Run php tests/assets.php for isolated checks.

Inventory: run php bin/inventory-schema.php, add synthetic items with php bin/inventory.php add NAME STATUS, and run php bin/inventory.php snapshot. The first run in each UTC month captures the current counts at that run time, not a reconstructed month-start state. Repeated runs leave it unchanged. Use php bin/inventory.php report to see counts.

For the optional local benchmark dataset, php bin/benchmark-seed.php appends to the original seed only when exactly 10,000 rows exist, up to 100,000 total; partial runs require inspection and are not automatically reset. Run php bin/benchmark.php for warm query measurements. Results: docs/FINAL_BENCHMARKS.md. Review findings and fixes: docs/CODE_REVIEW.md and docs/OPTIMIZATION_REPORT.md.

CSV export prefixes spreadsheet-formula-like text with an apostrophe while leaving numeric amount fields unchanged. If streaming fails after a download begins, the server logs a sanitized error; already-sent bytes cannot be recalled.

After the existing module schema commands, run php bin/migrate.php to apply versioned backend changes. Signed-in reviewers can verify an exact unique deposit, dismiss with a reason, or recheck up to 100 reviewed rows for late deposits. Both actor and reason are recorded.

After module schemas, php bin/migrate.php applies 002_job_history and 003_inventory_action_audit. Signed-in users can change an asset assignment and add inventory items. The jobs screen can run bounded asset expiry (100 per run) and the monthly snapshot, recording the actor, status, counts and sanitized error. Sync remains CLI-only; no scheduler is installed.

Sign-in is rate limited across local sessions: five failed attempts lock it for one minute. Run php bin/migrate.php after module schemas to apply login and idempotency changes.

Synchronization finalization checks the claimed attempt and generation so a late worker cannot replace a newer result.

Run php bin/migrate.php after module schemas to apply all versioned changes. Tracked jobs now include CLI synchronization, bank matching, asset expiry and inventory snapshots. Bank matching processes at most 100 rows per browser run and 3,000 per CLI run; the browser may limit matching to one import. Sync runs process at most 100 records and remain CLI-only. Queue/requeue and imports record actor information; HTTP status is stored without response bodies.
