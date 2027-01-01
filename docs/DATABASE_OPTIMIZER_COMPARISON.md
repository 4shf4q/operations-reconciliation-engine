# Why the report optimization helped MariaDB but not MySQL

Investigation and change by Claude Code, 2027-01-02, at the owner's request and with the owner's approval. The change is in commit `639b5a5`. The owner's own code review is still pending.

In this document, "baseline" is `v0.1-baseline` (inner joins) and "optimized" is `v0.2-optimized` (`LEFT JOIN`). "Conditional join" is the new change.

## Summary

The optimization changed two inner joins to `LEFT JOIN`. It can help in two separate ways.

1. **Totals query: join elimination.** The totals need no column from `branches` or `customers`. With `LEFT JOIN`, MariaDB proves this and drops both tables. MySQL 9.7.4 does not, and still performs 100,000 primary key lookups. This is why MySQL showed no gain.
2. **Both queries: a safe join order.** With inner joins, an optimizer may start from `branches`. If index statistics are wrong, it does, and the first page becomes slow. `LEFT JOIN` forces it to start from `collections`. This protects both engines, but only matters when the statistics are wrong.

With accurate statistics, the first page takes 1 to 2 ms on both engines, before and after the change.

The report now joins the two tables only when a query uses them. In one controlled session, the MySQL totals median fell from 183.4 to 43.8 ms. MariaDB, which already skipped the joins, changed little: 38.5 to 35.9 ms.

## Queries

Filter: `status = 'posted'`, which matches 50,000 of 100,000 collections.

```sql
-- Totals
SELECT COUNT(*) AS count, COALESCE(SUM(c.amount),0) AS total
FROM collections c
[LEFT] JOIN branches b ON b.id=c.branch_id
[LEFT] JOIN customers u ON u.id=c.customer_id
WHERE c.status='posted';

-- First page
SELECT c.id, c.business_date, b.name AS branch, u.name AS customer, c.status, c.method, c.amount
FROM collections c
[LEFT] JOIN branches b ON b.id=c.branch_id
[LEFT] JOIN customers u ON u.id=c.customer_id
WHERE c.status='posted'
ORDER BY c.business_date DESC, c.id DESC LIMIT 50 OFFSET 0;
```

The baseline uses `JOIN`. The optimized version uses `LEFT JOIN`.

## Execution plans with accurate statistics

Captured after `ANALYZE TABLE`. `c` is collections, `b` is branches, `u` is customers.

### Totals

| Engine | Version | Plan (table: access, key, estimated rows) |
|---|---|---|
| MySQL 9.7.4 | Baseline | c: ALL, none, 99,846; b: eq_ref, PRIMARY, 1; u: eq_ref, PRIMARY, 1 |
| MySQL 9.7.4 | Optimized | c: ALL, none, 99,846; b: eq_ref, PRIMARY, 1; u: eq_ref, PRIMARY, 1 |
| MariaDB 12.3.4 | Baseline | c: ALL, none, 99,846; b: eq_ref, PRIMARY, 1; u: eq_ref, PRIMARY, 1 |
| MariaDB 12.3.4 | Optimized | **c: ALL, none, 99,846** |

MySQL, optimized, `EXPLAIN ANALYZE`:

```text
-> Aggregate: sum(c.amount), count(0)  (cost=19379 rows=1) (actual time=413..413 rows=1 loops=1)
    -> Nested loop left join  (cost=17078 rows=9985) (actual time=0.153..402 rows=50000 loops=1)
        -> Nested loop left join  (cost=13583 rows=9985) (actual time=0.149..198 rows=50000 loops=1)
            -> Filter: (c.`status` = 'posted')  (cost=10089 rows=9985) (actual time=0.143..70.6 rows=50000 loops=1)
                -> Table scan on c  (cost=10089 rows=99846) (actual time=0.14..53.2 rows=100000 loops=1)
            -> Single-row covering index lookup on b using PRIMARY (id = c.branch_id)  (cost=0.25 rows=1) (actual time=0.00228..0.00233 rows=1 loops=50000)
        -> Single-row covering index lookup on u using PRIMARY (id = c.customer_id)  (cost=0.25 rows=1) (actual time=0.0038..0.00385 rows=1 loops=50000)
```

The baseline plan is the same with `inner join` in place of `left join`. Per-row instrumentation makes `EXPLAIN ANALYZE` slower than the normal query, so use its row and loop counts, not its times, for comparison.

MariaDB, `ANALYZE FORMAT=JSON`, main values:

| Version | Table | Loops | Rows read per loop | Query time |
|---|---|---:|---:|---:|
| Baseline | c | 1 | 100,000 | 162.4 ms |
| | b | 50,000 | 1 | |
| | u | 50,000 | 1 | |
| Optimized | c | 1 | 100,000 | 41.5 ms |

Session counters confirm it. None of these plans uses a temporary table or filesort.

| Engine | Version | Handler_read_rnd_next (scan) | Handler_read_key (lookups) |
|---|---|---:|---:|
| MySQL | Baseline | 100,001 | 100,001 |
| MySQL | Optimized | 100,001 | 100,001 |
| MariaDB | Baseline | 100,001 | 100,000 |
| MariaDB | Optimized | 100,001 | 0 |

### First page

All four plans are the same:

1. Read `collections_date_id` backwards, which already gives the requested order.
2. Stop after 186 index entries, when 50 posted rows are found.
3. Look up 50 branches and 50 customers by primary key.

There is no temporary table or filesort. MySQL, optimized:

```text
-> Limit: 50 row(s)  (cost=4998 rows=5) (actual time=0.461..0.768 rows=50 loops=1)
    -> Nested loop left join  (cost=4998 rows=5) (actual time=0.46..0.763 rows=50 loops=1)
        -> Nested loop left join  (cost=2501 rows=5) (actual time=0.455..0.652 rows=50 loops=1)
            -> Filter: (c.`status` = 'posted')  (cost=4.55 rows=5) (actual time=0.449..0.626 rows=50 loops=1)
                -> Index scan on c using collections_date_id (reverse)  (cost=4.55 rows=50) (actual time=0.0831..0.603 rows=186 loops=1)
            -> Single-row index lookup on b using PRIMARY (id = c.branch_id)  (cost=0.25 rows=1) (actual time=264e-6..288e-6 rows=1 loops=50)
        -> Single-row index lookup on u using PRIMARY (id = c.customer_id)  (cost=0.25 rows=1) (actual time=0.002..0.00205 rows=1 loops=50)
```

## Is join elimination the cause?

Yes, for the totals. MariaDB has a switch for it. Medians of 15 runs:

| MariaDB totals, `LEFT JOIN` | Median ms | Tables read |
|---|---:|---|
| `table_elimination=on` (default) | 45.8 | c |
| `table_elimination=off` | 147.2 | c, b, u |
| Inner join baseline, for comparison | 141.8 | c, b, u |

Without elimination, the optimized query is as slow as the baseline. MariaDB can drop a table when it is outer joined on a unique key and no column of it is used. Inner joins are not dropped, because an inner join could remove rows.

MySQL kept both tables in every plan seen here, including with its hypergraph optimizer. A MySQL feature request for this exists: [bug 101693](https://bugs.mysql.com/bug.php?id=101693).

## Wrong statistics and join order

Earlier documents record a slower MariaDB baseline: 504.9 ms on 10.4 and 533.0 ms on 12.3.4. With accurate statistics, this investigation measured only about 130 ms on 12.3.4. The likely reason is a different plan.

[BASELINE_BENCHMARKS.md](BASELINE_BENCHMARKS.md) recorded a plan that starts from `branches` and estimates **1** collection per branch. The real number is 10,000. The same plan appeared here on MariaDB right after the bulk load, and changed by itself before the timed runs, probably when InnoDB updated its statistics.

Forcing that plan on MariaDB 12.3.4 took 192.3 ms for the totals and 352.9 ms for the page. The sum, 545 ms, is close to the recorded 533.0 ms. This supports the explanation, but the old server state cannot be checked again.

To see whether MySQL has the same risk, the stored statistic for `branch_id` was deliberately set to look unique. This is an artificial state. Medians of 15 runs on MySQL 9.7.4:

| Query | Inner join | LEFT JOIN |
|---|---:|---:|
| Totals | 347.1 ms | 222.2 ms |
| First page | 428.6 ms | 1.7 ms |

The slow MySQL page, `EXPLAIN ANALYZE`:

```text
-> Limit: 50 row(s)  (actual time=500..500 rows=50 loops=1)
    -> Sort: c.business_date DESC, c.id DESC, limit input to 50 row(s) per chunk  (actual time=500..500 rows=50 loops=1)
        -> Stream results  (cost=5.1 rows=1) (actual time=0.076..470 rows=50000 loops=1)
            -> Nested loop inner join  (cost=5.1 rows=1) (actual time=0.0702..417 rows=50000 loops=1)
                -> Nested loop inner join  (cost=4.75 rows=1) (actual time=0.0633..297 rows=50000 loops=1)
                    -> Covering index scan on b using name  (cost=1.25 rows=10) (actual time=0.0271..0.0433 rows=10 loops=1)
                    -> Filter: (c.`status` = 'posted')  (cost=0.251 rows=0.1) (actual time=14.4..29.1 rows=5000 loops=10)
                        -> Index lookup on c using branch_id (branch_id = b.id)  (cost=0.251 rows=1) (actual time=0.0239..27.3 rows=10000 loops=10)
                -> Single-row index lookup on u using PRIMARY (id = c.customer_id)  (cost=0.35 rows=1) (actual time=0.0021..0.00216 rows=1 loops=50000)
```

It reads and joins 50,000 rows and sorts them (`Using temporary; Using filesort`) to return 50. The same edit did not change the plan on MariaDB, so this state was not reproduced there.

Conclusion: `LEFT JOIN` is also useful on MySQL as protection against a bad join order, although a normal benchmark does not show it.

## Optimizer experiment method

- Two private temporary servers on one shared Windows computer: MySQL 9.7.4 and MariaDB 12.3.4, default settings, 128 MB InnoDB buffer pool. PHP 8.6.1 with mysqli prepared statements.
- Synthetic data from the project seeds: 100,000 collections, 14,000 customers, 10 branches.
- Warm cache. Versions were alternated in each round to spread the effect of other load. The engines were timed one after the other.
- Result rows were compared, not only times.
- These experiments ran before the change below, in a different session from its final benchmark. Do not compare times between the two.

## Options tested

| Option | MySQL totals | MariaDB totals | Decision |
|---|---:|---:|---|
| Current code | 204.6 ms | 45.8 ms | |
| Totals without the joins | 62.0 ms | 37.8 ms | **Implemented** |
| Also index `(status, amount)` | 29.6 ms | 24.1 ms | Not recommended |
| Index `(status, amount)`, joins kept | 241.2 ms | 44.1 ms | No benefit |
| MySQL hypergraph optimizer, joins kept | 117.6 ms | | Not recommended |

- **Index:** it only suits a status filter without dates or method, and every insert must maintain it. Insert cost was not measured for this index. Another covering index was rejected earlier, see [FINAL_BENCHMARKS.md](FINAL_BENCHMARKS.md).
- **Hypergraph optimizer:** it used hash joins but still read both tables. It is off by default and specific to MySQL.

Deep pages are a separate matter. At offset 49,950, both engines scan and sort. Selecting the 50 ids first and joining afterwards reduced the median from 197.9 to 66.0 ms on MySQL and from 131.8 to 42.0 ms on MariaDB. It was slightly slower on the first page (1.3 to 1.6 ms on MySQL). It adds complexity for pages that are probably rarely opened, so it was not added.

## Conditional join

`reportStatement()` in `report.php` now adds the joins only when the selected columns or the filters use `b.` or `u.`:

```php
$joins = preg_match('/\b[bu]\./', $select . $where) ? ' LEFT JOIN branches b ON b.id=c.branch_id LEFT JOIN customers u ON u.id=c.customer_id' : '';
$sql = $select . ' FROM collections c' . $joins . $where;
```

It is the same on both engines and adds no index or schema change. The result stays the same: each `LEFT JOIN` is on a primary key, so it neither removes nor multiplies collections, and all current filters use `collections` only. The totals plan is now one table on both engines: `c: ALL, none, about 99,846 rows`. Page and export queries are unchanged.

### Final benchmark

2027-01-02, all four versions in the same session on each engine. Same servers, settings and dataset as above, `ANALYZE TABLE` first, 25 warm runs per version in five rounds with alternating order, through the application's own function. Filter: `status = 'posted'`. Median ms, range in brackets.

| Version | MySQL totals | MariaDB totals | MySQL page | MariaDB page |
|---|---:|---:|---:|---:|
| `v0.1-baseline` | 181.4 (167.9-253.8) | 132.5 (122.8-255.3) | 1.4 (1.2-2.6) | 1.0 (1.0-1.5) |
| `v0.2-optimized` | 178.4 (171.4-229.7) | 40.4 (36.2-83.6) | 1.2 (1.2-2.1) | 1.1 (1.0-4.5) |
| Before this change | 183.4 (171.7-271.4) | 38.5 (35.6-43.5) | 1.3 (1.2-1.9) | 1.1 (1.0-1.7) |
| Conditional join | 43.8 (38.5-63.9) | 35.9 (30.1-71.3) | 1.3 (1.2-1.9) | 1.0 (0.9-1.5) |

No regression was measured. The small MariaDB difference is within the run ranges.

### Correctness

- For 81 combinations of date, status and method, all four versions gave identical totals, export rows and two pages on both engines. Nine combinations have no rows. Count and sum also matched the exported rows each time.
- `tests/run.php` now checks empty totals, a collection with a missing branch, a collection with a NULL customer, and that the totals plan reads one table. The real schema does not allow such missing or NULL relations.
- All 17 test scripts passed on both engines.

## Limitations

- One shared computer. Small differences mean nothing. Do not use these numbers to rank MySQL against MariaDB.
- Warm cache, one data size and one evenly distributed synthetic dataset. No concurrent users.
- MariaDB 10.4 was not tested again. The original server state cannot be reproduced, so the explanation of the old baselines remains an inference.
- The totals still scan the whole table and will grow with the data.

## References

- [MariaDB: table elimination](https://mariadb.com/kb/en/table-elimination-in-mariadb/)
- [MySQL 9.7: outer join optimization](https://dev.mysql.com/doc/refman/9.7/en/outer-join-optimization.html)
- [MySQL bug 101693: outer join elimination not implemented](https://bugs.mysql.com/bug.php?id=101693)
