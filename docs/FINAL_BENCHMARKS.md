# Final benchmarks

Baseline `v0.1-baseline` (`fb6d574`) against optimized code (`26a7493`), measured on 2026-12-30. BASELINE_BENCHMARKS.md is unchanged.

## Method

Both versions ran against the same database: 100,000 collections and 14,000 customers from the deterministic seed. PHP 8.6.1, MariaDB 10.4.11 with a 16 MB buffer pool, Windows, shared local server. The baseline ran from an export of its Git tag. Versions were alternated within one session, so both saw similar machine load and a warm cache. No index or server setting was changed.

## Totals and first page, status=posted

`php bin/benchmark.php`, three alternating rounds with three warm runs each (nine runs per version).

| Version | Median ms | Min ms | Max ms | PHP peak bytes |
|---|---:|---:|---:|---:|
| Baseline | 504.9 | 470.9 | 644.6 | 2,097,152 |
| Optimized | 55.6 | 40.7 | 63.4 | 2,097,152 |

About 9 times faster. Both return 50 rows, count 50,000 and total 25,024,500.00.

## HTTP, PHP development server

Five warm requests per version after one warm-up. Every response was byte-identical between versions.

| Request | Baseline median ms (range) | Optimized median ms (range) | Bytes |
|---|---:|---:|---:|
| posted, page 1 | 623.4 (468.7-782.9) | 59.2 (50.3-83.4) | 7,988 |
| posted, page 1000 | 798.6 (698.5-815.6) | 200.4 (172.2-207.9) | 7,982 |
| January 2025, page 1 | 115.5 (100.1-130.0) | 17.2 (14.5-23.6) | 8,033 |
| posted CSV, 50,000 rows | 950.8 (770.9-1178.4) | 293.9 (238.1-305.2) | 3,372,331 |
| lookup `Customer` | 3.6 (3.4-19.9) | 4.0 (3.9-18.5) | 3,393 |

The lookup query was not changed; its difference is within the noise.

## EXPLAIN, status=posted

Baseline page query:

| Table | Type | Key | Rows | Extra |
|---|---|---|---:|---|
| branches | index | name | 10 | Using index; Using temporary; Using filesort |
| collections | ref | branch_id | 5547 | Using where |
| customers | eq_ref | PRIMARY | 1 | |

Optimized page query:

| Table | Type | Key | Rows | Extra |
|---|---|---|---:|---|
| collections | index | collections_date_id | 50 | Using where |
| branches | eq_ref | PRIMARY | 1 | |
| customers | eq_ref | PRIMARY | 1 | |

Optimized totals query: `collections` only, full scan, 99,846 estimated rows.

## Rejected: covering index

`(status, business_date, id, method, amount)` on a temporary copy of the table, median of three runs:

| Measurement | Without index | With index |
|---|---:|---:|
| posted totals, ms | 45.04 | 428.38 |
| posted page 1000, ms | 129.84 | 183.87 |
| insert 10,000 rows, ms | 254 | 408 |

It made reads and writes slower here, so it was not added. The cause was not investigated, and a server with a larger buffer pool could behave differently.

## Limitations

- Local, synthetic measurements on a busy desktop. They are not production results and should not be scaled to larger tables.
- Earlier in the same session the unchanged baseline measured 1551-1897 ms, so absolute times vary; the alternating comparison is the reliable part.
- Cold cache was not measured, because clearing it would affect other applications on the shared server.
- Totals still scan every matching row, and deep pages still sort. Both grow with the data.
- Parallel users and tables above 100,000 rows were not tested.

- Added 2027-01-01: these results are for MariaDB. On MySQL 9.7.4 the same change made no measurable difference. See Phase H in FINAL_TECHNICAL_REPORT.md.

- Added 2027-01-02: the results above are historical and unchanged. Later controlled measurements, and the likely reason for the slow baseline, are in [DATABASE_OPTIMIZER_COMPARISON.md](DATABASE_OPTIMIZER_COMPARISON.md). Do not combine the two sets.
