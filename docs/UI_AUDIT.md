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
