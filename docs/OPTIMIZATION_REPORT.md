# Optimization report

Corrections made after the independent review in CODE_REVIEW.md. The review and the changes are AI-assisted work by Claude Code, not owner corrections. Measurements are in FINAL_BENCHMARKS.md.

| Finding | Before | After | Evidence | Commit |
|---|---|---|---|---|
| F1 | Project folder readable through a parent web server | `.htaccess` and `public/.htaccess`; CLI check in `bin/benchmark.php` and `tests/*.php` | `.env`, `.git/HEAD` and test scripts: 200 before, 403 after; report and lookup still 200 | `819f268` |
| F2 | `reportStatement()` used inner joins | LEFT JOIN in `report.php` | Median 504.9 to 55.6 ms; identical responses; plan checks in `tests/run.php` | `313cecc` |
| F3 | 401 marked records failed for good | 401 is retried; `sync.php requeue REF` | `tests/sync-worker.php`; three failed records recovered | `26a7493` |
| F4 | 400 was retried | 400 is rejected at once | `tests/sync-worker.php` | `26a7493` |
| F5 | Server default SQL mode | Strict mode set in `database()` | Invalid UTF-8 and over-long text rejected in `tests/run.php` | `3816afe` |
| F6 | NUL byte in a date gave 500 | Date shape checked first | Filter test; HTTP 400 | `3816afe` |
| F7 | Extension to a past date accepted | Rejected | `tests/assets.php` | `8cb8bc4` |
| F8 | Holder spaces stored | Trimmed | `tests/assets.php` | `8cb8bc4` |
| F9 | CSV export ran an unused totals query | Totals run only for the page | Export still 50,000 rows, 25,024,500.00 | `f15a3a6` |
| F10 | Contradictory documentation | Corrected | README, API and database documents | documentation commit |

New tests for F2-F8 were run against the old behaviour. The F2, F3, F5, F6 and F8 checks failed there as expected. The F4 and F7 checks come later in the same scripts and were not reached; those two defects were reproduced separately during the review.

## Why LEFT JOIN is safe here

`branch_id` and `customer_id` are NOT NULL and have enforced foreign keys, so every collection has exactly one branch and one customer. Both join types therefore return the same rows. With LEFT JOIN the optimizer must read `collections` first, can use the existing date index in order for page 1, and can skip the joined tables when only totals are needed. If either column ever becomes nullable, rows without a branch or customer would appear with an empty name instead of disappearing.

## Not changed

No index was added; the tested covering index was slower. Remaining opportunities are listed in CODE_REVIEW.md.

## Later change (2027-01-02)

The report now joins branches and customers only when a query uses them (`639b5a5`). This gives MySQL the gain on totals that MariaDB already had. See [DATABASE_OPTIMIZER_COMPARISON.md](DATABASE_OPTIMIZER_COMPARISON.md).
