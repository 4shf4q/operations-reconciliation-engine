# Baseline benchmarks

Initial T1 observation, 10,000 collection rows, 14,000 customers, deterministic seed; PHP 8.6.1 and MariaDB 10.4.11. Local warm-process SQL `SELECT COUNT(*), SUM(amount) FROM collections WHERE status='posted'` took 4.984, 4.818 and 5.989 ms (median 4.984 ms); PHP peak allocated memory 2,097,152 bytes. This is not a cold-cache measurement and is not the required 100,000-row benchmark.

EXPLAIN for the joined posted report ordered by business_date DESC, id DESC, LIMIT 50: branches index name, estimated 10 rows, temporary table and filesort; collections ref branch_id, estimated 1 row per branch with where; customers eq_ref PRIMARY, estimated 1. These estimates did not reflect actual joined cardinality. Initial unfiltered report HTTP response 7,904 bytes; `Customer` lookup response 3,393 bytes for 100 entries; posted CSV 332,280 bytes. Results are single local observations and not production claims.

100,000-row benchmark, cold measurements and repeated HTTP timings: pending.
