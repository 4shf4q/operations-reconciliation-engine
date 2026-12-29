# Baseline benchmarks

Initial T1 observation, 10,000 collection rows, 14,000 customers, deterministic seed; PHP 8.6.1 and MariaDB 10.4.11. Local warm-process SQL `SELECT COUNT(*), SUM(amount) FROM collections WHERE status='posted'` took 4.984, 4.818 and 5.989 ms (median 4.984 ms); PHP peak allocated memory 2,097,152 bytes. This is not a cold-cache measurement and is not the required 100,000-row benchmark.

EXPLAIN for the joined posted report ordered by business_date DESC, id DESC, LIMIT 50: branches index name, estimated 10 rows, temporary table and filesort; collections ref branch_id, estimated 1 row per branch with where; customers eq_ref PRIMARY, estimated 1. These estimates did not reflect actual joined cardinality. Initial unfiltered report HTTP response 7,904 bytes; `Customer` lookup response 3,393 bytes for 100 entries; posted CSV 332,280 bytes. Results are single local observations and not production claims.

At the time of this initial T1 observation, the larger benchmark and repeated HTTP measurements had not yet been run.

## 100,000-row baseline

Dataset: 100,000 collections and 14,000 customers; deterministic formulas in bin/seed.php and bin/benchmark-seed.php (no random seed). Added 90,000 rows in batches of 500. Database drive free bytes before/after: 25,264,455,680 / 25,250,824,192; observed decrease 13,631,488 bytes. Measured later: local database directory 35,125,821 bytes, remote database directory 134,263 bytes, project directory 146,330 bytes. Sizes are file-length observations, not a full accounting of shared server files or logs.

PHP 8.6.1 CLI, MariaDB 10.4.11, localhost. Command: php bin/benchmark.php. Filter status=posted, no date or method filter; page 1, 50 rows, descending business date and ID; totals and page query timed together. Count 50,000, total 25,024,500.00. First warm-up 713.177 ms; repeated warm runs 534.100, 537.049, 549.903 ms; median 537.049 ms. PHP peak allocated memory 2,097,152 bytes. These are local measurements, not production claims. The first run was not confirmed cold; cold-cache measurements were not performed because clearing shared database server caches would affect other applications.

EXPLAIN joined report: branches index name, estimated 10 rows, temporary table and filesort; collections ref branch_id, estimated 1 row; customers eq_ref PRIMARY, estimated 1 row. Estimates may differ from actual cardinality.

Local HTTP, status=posted, page 1, warmed server: 557.2801, 559.9357, 686.2589 ms; median 559.9357 ms; each response 7,980 bytes. Lookup prefix Customer: 3,393 bytes for 100 results. HTTP timing includes the local client. No cold HTTP run was measured.
