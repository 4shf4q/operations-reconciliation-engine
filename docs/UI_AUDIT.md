# Phase D audit and design system

Recorded 2026-12-30 at commit `a23caaa`, before UI changes. AI-assisted work by Claude Code.

## State before Phase D

| Module | Route | CLI | Data in the demo database |
|---|---|---|---|
| Collections | `/index.php` (report, CSV) | `bin/seed.php`, `bin/benchmark.php` | 100,000 collections, 10 branches |
| Customer lookup | `/lookup.php` (JSON) | none | 14,000 customers |
| Synchronization | `/remote.php` (simulated System B) | `bin/sync.php enqueue, run, requeue` | 40 records, 64 attempts |
| Reconciliation | none | `bin/reconcile.php import, deposit, run` | empty |
| Assets | none | `bin/assets.php create, transfer, assign, extend, return, expire` | empty |
| Inventory | none | `bin/inventory.php add, snapshot, report` | empty |

Tests: `tests/run.php`, `reconcile.php`, `assets.php`, `inventory.php`, `sync.php`, `sync-worker.php`. There was no sign-in, session or browser write. Screenshot: `screenshots/before-phase-d.png`.

## Routes added

| Route | Access | Purpose |
|---|---|---|
| `/index.php` | read | Overview. Old report URLs with filters redirect to `/collections.php` |
| `/collections.php` | read | Report, filters, CSV |
| `/customers.php` | read | Directory and customer history |
| `/sync.php` | read; signed-in enqueue and requeue | Queue, attempts, System B record |
| `/reconciliation.php` | read; signed-in CSV import and matching | Imports, entries, reasons |
| `/assets.php`, `/inventory.php`, `/jobs.php` | read | Module status |
| `/health.php`, `/evidence.php` | read | Sanitized status, engineering evidence |
| `/login.php`, `/logout.php` | sign-in | Local demo session |

`/lookup.php` and `/remote.php` are unchanged.

## Design system

- Bootstrap, Bootstrap Icons and Chart.js were not present in the project, and downloading them needs owner approval. The UI therefore uses its own CSS (`public/static/app.css`), small inline SVG icons drawn for this project (`ui.php`) and server-rendered SVG charts. There are no third-party assets, so there are no asset licenses to track.
- Navy sidebar, light neutral workspace, blue and teal accents, system fonts, visible focus, reduced-motion support.
- Chart colors `#1d4ed8` and `#0d9488` passed checks for color-vision separation (worst pair 22.2 against a target of 8) and 3:1 contrast on white. Every chart has a legend and a data table.
- A strict Content Security Policy allows only same-origin files and no inline script or style.

## Acceptance results (appended 2026-12-30)

Checked in headless Chrome at 1440, 1024 and 390 px on 14 views: no horizontal page overflow and no console or policy errors. The mobile menu, lookup states, a chart tooltip and the skip link were exercised by script. Signed-in forms were checked at 1440 and 390 px. No screen reader or other browser was tested. Screenshots of the running application are in `screenshots/`.

### Report timing after the UI change

`v0.2-optimized` and commit `1be831c`, alternated on the same 100,000-row data. HTTP values are medians of five warm requests, SQL values medians of nine.

| Request | v0.2 ms | New UI ms |
|---|---:|---:|
| Totals and first page, SQL | 65.1 | 47.2 |
| Posted, page 1 | 58.2 | 53.6 |
| Posted, page 1000 | 184.4 | 189.1 |
| January 2025, page 1 | 13.7 | 18.1 |
| Posted CSV, 50,000 rows | 349.1 | 300.5 |

The report SQL did not change, so these differences are noise plus a few milliseconds for the session and layout. The CSV is byte-identical. Report pages grew from about 8 KB to 30 KB. New pages: overview 194.6 ms (it aggregates twelve months), customers 19.6 ms, reconciliation 7.1 ms.

### Controls deferred to Phase E

| Screen | Missing | Backend needed |
|---|---|---|
| Reconciliation | Resolve or dismiss a review row; recheck late deposits | E1: audited resolution with actor and reason |
| Reconciliation | The stored reason for a decision | E1: today it is derived from current data |
| Synchronization | Send due records from the browser | E2: bounded job service. The worker can run for minutes and calls port 18880 |
| Synchronization | HTTP status or response of an attempt | E2: attempts store only a result word |
| Assets | Transfer, extend, return, assign | E2: the functions exist, but the audit has no actor |
| Inventory | Capture a snapshot, add items | E2: guarded action |
| Jobs | Run history, failed and empty runs | E2: job history table |
| CSV export | Formula-text protection, failure after the first bytes | E3 |
| Sign-in | Attempt limit beyond a half-second delay | E3 |
