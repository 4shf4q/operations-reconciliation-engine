# Operations & Reconciliation Engine

A small operations back office in plain PHP with MariaDB or MySQL: collection reporting, API synchronization, bank reconciliation, asset assignments and inventory snapshots.

This is an independent portfolio project. It was developed with OpenAI Codex and Claude Code, uses synthetic data only and is not production code. [How it was built](#how-it-was-built)

![Overview screen with key figures and collections by month](docs/screenshots/overview-1440.png)

## Features

| Module | What it does |
|---|---|
| Collections | Filters 100,000 rows by date, status and method, with exact totals and a streamed CSV export |
| Synchronization | Sends records to a simulated second system with idempotency keys, up to five attempts and requeue |
| Bank reconciliation | Imports a CSV and verifies only exact, unique matches. A person decides the rest, with a recorded reason |
| Assets | Lends, extends, returns and reassigns assets, with an audit history |
| Inventory | Compares current counts with monthly snapshots that never change |
| Jobs | Runs small jobs from the browser or command line and records each result |

The interface uses local CSS, JavaScript and SVG and loads nothing from other servers. Reading needs no sign-in, but only this computer can connect. Every change needs a sign-in and a form token.

| Collections | Synchronization |
|---|---|
| ![Collections report with filters](docs/screenshots/collections-1440.png) | ![Synchronization queue](docs/screenshots/synchronization-1440.png) |

| Bank reconciliation | Assets |
|---|---|
| ![Bank rows that need a decision, with reasons](docs/screenshots/reconciliation-1440.png) | ![Assets with temporary and overdue assignments](docs/screenshots/assets-1440.png) |

| Inventory | Overview at phone width |
|---|---|
| ![Inventory counts and snapshots](docs/screenshots/inventory-1440.png) | <img src="docs/screenshots/overview-390.png" alt="Overview at 390 pixels" width="260"> |

These are screenshots of the running demo. References such as `worker_...` are records left by the automated tests.

## Architecture

```mermaid
flowchart LR
    Browser --> Screens["Screens<br>public/"]
    CLI["Commands<br>bin/"] --> Modules
    Screens --> Modules["Module functions<br>report, sync, reconcile,<br>assets, inventory, jobs"]
    Modules --> A[("System A<br>portfolio_ops_demo")]
    CLI -->|"HTTP with a shared secret and an idempotency key"| API["Simulated System B API<br>public/remote.php"]
    API --> B[("System B<br>portfolio_ops_remote_demo")]
```

The screens and commands share the same functions, so the rules exist once. Synchronization runs only from the command line because it can take minutes.

## How it was built

- **Requirements:** the project owner set the goals, scope and working rules, and approved the later optimization and release steps.
- **Implementation:** OpenAI Codex and Claude Code wrote the code, tests and documentation, and reviewed each other's work. The [AI development log](docs/AI_DEVELOPMENT_LOG.md) shows which tool did what.
- **Testing:** 17 automated test scripts check the behavior. The AI tools wrote and ran them, so a passing test is not a human code review.

The technical report states the current [review status](docs/FINAL_TECHNICAL_REPORT.md#review-status) and the owner's [source code declaration](docs/FINAL_TECHNICAL_REPORT.md#source-code-ownership-declaration).

## Setup

You need PHP 8.1 or later with mysqli, curl and mbstring, and a local MariaDB or MySQL server. The installation was tested on MariaDB 12.3.4 and MySQL 9.7.4. The seed needs at least 6 GB free on the database drive and stops if PHP cannot read the free space there, which can happen when the database runs in a container. No Composer or framework installation is required. On Windows PowerShell, open the project directory and run `php -v`; ensure your selected PHP executable has those extensions (`php -m`).

1. In Windows PowerShell, run `Copy-Item .env.example .env`. Edit `.env` with your local database login and a random `API_SECRET` of at least 32 characters.
2. Create the databases, tables and synthetic data:

   ```sh
   php bin/setup.php
   php bin/seed.php
   php bin/sync-schema.php
   php bin/reconcile-schema.php
   php bin/asset-schema.php
   php bin/inventory-schema.php
   php bin/migrate.php
   php bin/demo-seed.php
   ```

3. Run `php bin/create-login.php NAME` and put the two printed values in `.env`.
4. Start `php -S 127.0.0.1:18880 -t public` and open <http://127.0.0.1:18880>.

Setup creates only the two demo databases and refuses to touch existing ones. The seed commands refuse tables that already contain data. On 2027-01-01 these steps were repeated from empty databases on both servers, and all test scripts passed.

`seed.php` creates 10,000 collections. For the 100,000 used in the measurements, also run `php bin/benchmark-seed.php`.

Serve only `public/`. Under Apache, the included `.htaccess` files block everything else if `AllowOverride` permits them. Other web servers need an equivalent rule.

## Demo walkthrough

1. **Overview:** point at a month in the chart, or open it as a table.
2. **Collections:** filter by date and status, then download the CSV.
3. **Synchronization:** sign in, queue a record, run `php bin/sync.php run` and open the record to compare both systems.
4. **Bank reconciliation:** filter by Review. Each row says why it was not matched. Select Decide to verify it against its deposit or dismiss it with a reason.
5. **Assets:** open an asset, lend it until a date and return it. The audit history shows who made each change.
6. **Inventory and jobs:** capture the month. The demo seed already captured it, so the counts do not change, and the run appears in the job history.

See the [reset-free walkthrough](docs/DEMO_WALKTHROUGH.md) for routes and expected results.

## Performance

**First measurements.** On 100,000 synthetic collections, the median time for the totals and first page fell from 504.9 ms to 55.6 ms after the query was changed (nine warm runs each, MariaDB 10.4, on a shared Windows computer). A repeat on MariaDB 12.3.4 fell from 533.0 ms to 46.6 ms. Two later runs of the optimized code alone, on the first server, had medians of 108.8 ms and 163.2 ms, so times vary with load.

On MySQL 9.7.4 the same change made no measurable difference (188.3 ms before, 186.4 ms after). [Method and all results](docs/FINAL_BENCHMARKS.md)

**Latest controlled measurements.** A later investigation found the reason: MariaDB drops the two joins that the totals do not need, and MySQL does not. The report now leaves them out itself. Totals query only, 25 warm runs each, with fresh index statistics:

| Version | MySQL 9.7.4 | MariaDB 12.3.4 |
|---|---:|---:|
| First version | 181.4 ms | 132.5 ms |
| After the first change | 178.4 ms | 40.4 ms |
| Current | 43.8 ms | 35.9 ms |

The first MariaDB measurements probably used a poor execution plan caused by wrong index statistics. This is an inference, because that server state cannot be reproduced. Do not combine numbers from the two sets. [Plans, method and limits](docs/DATABASE_OPTIMIZER_COMPARISON.md)

## Tests

Keep the server from step 4 running for the synchronization tests. Run the scripts one at a time, because some share a database lock.

```sh
php tests/run.php
php tests/ui.php
```

`tests/` holds 17 scripts that cover the report, each module, sign-in, the screens, and two processes acting at once. Two need care:

- `tests/ui.php` starts its own server, scopes matching to its own import and removes its own rows. Other integration tests retain fictional records.
- `tests/sync-worker.php` needs the server started with `DEMO_TEST_MODE=1` and sends every due record. Do not run it against a normal server, with unrelated due records, or together with `tests/ui.php`.

Results of every script: [test results](docs/TEST_RESULTS.md).

## Troubleshooting

If PHP reports a missing extension, enable it in the selected PHP installation. If setup says a database already exists, keep it. To upgrade an existing installation, run the four `*-schema.php` commands and `php bin/migrate.php` from step 2; they create only what is missing. If sign-in is unavailable, generate login settings as above and restart only your own server. If port 18880 is busy, check the running local server; the sync worker specifically expects the simulator on 18880.

## Command reference

| Command | Purpose |
|---|---|
| `php bin/sync.php enqueue REF KEY PAYLOAD` | Queue a record |
| `php bin/sync.php run` | Send up to 100 due records |
| `php bin/sync.php requeue REF` | Make a failed record due again |
| `php bin/reconcile.php deposit REF USD 10.00` | Add a fictional deposit |
| `php bin/reconcile.php import FILE.csv` | Import bank rows with the columns `date,reference,currency,amount` |
| `php bin/reconcile.php run` | Match up to 3,000 pending rows |
| `php bin/assets.php` | Transfer, extend, return, assign or expire assets |
| `php bin/inventory.php add NAME STATUS` | Add an item |
| `php bin/inventory.php snapshot` | Capture the current month once |
| `php bin/jobs.php asset_expiry` | Return overdue assets and record the run |

## Known limits

- No scheduler is installed. Late deposits are matched only when someone runs a recheck.
- An interrupted job stays marked as running, and a CSV download that fails midway cannot be taken back.
- Totals read every matching row and deep pages still sort, so both slow down as data grows.
- Only Chrome was used to check the screens. No screen reader was tested.

More detail: [technical report](docs/FINAL_TECHNICAL_REPORT.md), [optimizer comparison](docs/DATABASE_OPTIMIZER_COMPARISON.md), [database](docs/DATABASE.md), [API](docs/API_DOCUMENTATION.md), [code review](docs/CODE_REVIEW.md), [optimization](docs/OPTIMIZATION_REPORT.md), [interface checks](docs/UI_AUDIT.md), [backend verification](docs/PHASE_E_VERIFICATION.md).

## License

[MIT](LICENSE)
