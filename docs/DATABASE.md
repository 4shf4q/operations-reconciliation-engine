# Database

## Setup and data

Setup creates the dedicated databases portfolio_ops_demo and portfolio_ops_remote_demo, refusing to proceed if either exists. The first contains branches, customers and collections. The remote database holds the simulator's received records. Every connection sets a strict SQL mode, so invalid or over-long values are rejected instead of altered. No destructive reset is provided. Currency amounts use DECIMAL(12,2); business dates are explicit. Seed commits batches of 500 and checks free space on the server data drive. Existing rows prevent reseeding; interrupted seeds need manual investigation.

## Synchronization

Sync uses local sync_records and sync_attempts plus remote received_records. A due attempt is claimed with a two-minute lease, recorded before HTTP, and finalized transactionally; five attempts maximum. No database transaction remains open during HTTP. A crash can leave an in_progress audit entry; a subsequent due run retries and eventually marks exhausted records failed. The requeue command resets a failed record to pending with zero attempts; its attempt history is kept.

## Reconciliation

Reconciliation tables: deposits, bank_imports, bank_entries and reconciliation_audit. Import identity is the file SHA-256. References are uppercase with spaces and hyphens removed. Unique deposit_id prevents reuse of a verified deposit. CLI import and reconciliation share a named database lock. Imports validate transactionally and enforce disk checks.

## Assets

Assets use assignment_version to prevent a stale transfer from overwriting a later assignment. Asset transitions and audit records are transactional. Expiry date is inclusive in UTC.

## Inventory

Inventory snapshot month starts at 00:00 UTC on day one. The first execution in that UTC month records current counts and capture time, even if late; it never creates a missed historical snapshot. Month and status keys are unique, and repeats do not rewrite existing counts.

## Migrations and later changes

Phase D changed no table. bin/demo-seed.php fills the empty bank, asset and inventory tables through the existing module functions. Two of its asset transfers use past dates, to show an expired and an overdue assignment; their audit times are the real time of the seed run.

Migration 001_review_decisions creates bank_review_decisions and records its version in schema_migrations. Manual review locks the bank row and candidate deposits, requires a unique bank reference and unique exact pending deposit, and commits both audit records with the state change. Dismissed entries are not reconsidered by the recheck.

Migration 002 adds job_runs and asset_audit_actors; browser asset changes record the signed-in actor in the same transaction as the asset audit. Migration 003 adds inventory_action_audit; browser item creation and actor audit are transactional. Job history records running, successful and failed executions for the bounded asset-expiry and inventory-snapshot jobs; a process interruption can leave a running row.

Migration 004 adds a shared persistent login throttle. Migration 005 changes the local and remote idempotency key columns to utf8mb4_bin, preserving existing values and treating ASCII case variants as distinct. Existing external-reference uniqueness remains case-insensitive.

A synchronization completion must match both its captured attempt count and the newest attempt ID under a row lock; stale results are marked superseded. This protects a newer claim and a reset/requeue from a late worker.

Migrations 006 and 007 add optional HTTP status to sync_attempts, sync_action_audit and bank_import_actors. Browser and CLI sync queue/requeue and bank imports record actors transactionally. Job history now covers CLI sync and browser/CLI matching as well as bounded asset expiry and inventory snapshots. Sync uses a local file lock, not a database lock, over HTTP. Job success means the run completed, even if individual records were scheduled for retry. Historical rows created before these migrations do not gain actors or HTTP statuses.

Browser bank matching is capped at 100 rows per request; CLI matching is capped at 3,000. A sync run handles at most 100 records in total, including exhausted leases and new attempts.
