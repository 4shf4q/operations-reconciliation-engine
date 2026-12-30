# Phase E warm performance comparison

Compared Phase D commit 0727ebd and the Phase E working tree with `php bin/benchmark.php`, alternating three rounds, three warm runs per version, against the same 100,000 collection rows, 14,000 customers and posted/page-1 query. PHP 8.6.1, MariaDB 10.4.11; no cache flush or server restart. Every run returned 50 rows, count 50,000 and total 25,024,500.00. PHP peak allocated memory was 2,097,152 bytes in both versions.

| Version | Nine warm timings (ms) | Median |
|---|---|---:|
| Phase D | 105.882, 89.846, 64.887, 48.696, 52.661, 64.282, 47.263, 48.967, 48.997 | 52.661 ms |
| Phase E | 58.836, 50.361, 52.096, 48.759, 56.255, 48.703, 48.603, 47.825, 57.510 | 50.361 ms |

No material regression was observed in this small local sample. Report SQL was unchanged; timing differences can reflect load and cache noise. A separate Phase E run produced 122.740, 144.682 and 61.261 ms, showing variability. EXPLAIN started from collections using collections_date_id and totals scanned collections. Cold cache, larger data and parallel-user workloads were not tested. These results are synthetic, not production measurements.
