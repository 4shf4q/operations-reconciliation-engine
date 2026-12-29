# Test results

No application tests have been run. Test runner is pending.

Bootstrap check: PHP lint passed for config.php, public/index.php and tests/run.php. php tests/run.php passed its UTC timezone check. No functional tests exist yet.

PHP lint passed for bin/setup.php and bin/seed.php. Setup and seed have not been executed or functionally tested.

T0: php bin/setup.php and php bin/seed.php exited 0; PHP lint passed for bin scripts. Functional report and synchronization tests remain pending.

T1: php tests/run.php passed isolated temporary-table tests for invalid filters including injection, totals, empty results and stable paging. Local HTTP: report 200, lookup limited to 100, sub-three-character query empty, wildcard and injection inputs empty, known exact prefix returned one. Posted CSV: 5,000 records, total 2,502,450. Invalid status returned 400. No cold-cache or 100,000-row benchmark yet.
