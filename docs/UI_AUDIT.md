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

## Phase F polish, 2026-12-31

The list of controls deferred to Phase E above is history: Phase E added them. This review covered every screen after those changes.

| Screen | Problem found | Change |
|---|---|---|
| Reconciliation | Review form, recheck and decisions shared one long panel; the form was far from the row | Separate panels, and a Decide link on each review row that selects it in the form |
| Reconciliation | Import had to be typed as a number; decisions showed raw words and internal row numbers | Import list, status badges and bank references |
| Assets | The form offered actions that were not possible and showed fields they did not use | Only possible actions, and only their fields. The server still checks every rule |
| Inventory | Two forms stood above the data | Data first, one panel per action |
| Jobs | Raw job keys, a column that was always empty, and a table 38 px too wide at 1024 px | Plain names, a result and a duration; no overflow |
| Health | Phase E tables were not checked | Added, including job history and sign-in limits |
| Evidence | Limits and tests described the state before Phase E | Updated |
| All | Weak focus color, browser-default selects, tile links with a small target | Darker focus ring, one select style, the whole tile is clickable |

Checked in headless Chrome, signed in, at 1440, 1024 and 390 px: no page or table overflow, no console or policy errors, and all text has a contrast of at least 4.5:1 (computed from the rendered colors; placeholder text not included). At 1440 px every Tab stop on five views (overview, collections, reconciliation, one asset, sign-in) had a visible focus ring. The mobile menu, lookup states, chart tooltip and skip link worked.

One browser run used the real forms with fictional values: wrong and correct sign-in, three queued records, a late deposit verified, a row dismissed, recheck, matching, an asset lent, extended and returned, a repeated snapshot and a job. The browser stopped a bad reference, a missing deposit and an unticked confirmation before sending.

Not tested: other browsers, screen readers, real phones. The page checks used a fresh server with a temporary sign-in.
