# API documentation

No endpoints have been implemented.

GET /lookup.php?q=prefix: local read-only customer prefix search, minimum three characters, at most 100 results, ordered by name and id. Invalid non-string or over-100-character input returns 400.

POST /remote.php accepts local requests with X-API-Secret and JSON external_ref, idempotency_key, payload. A repeated identical key returns the same ID; a conflicting key or external reference returns 409. Authentication fails with 401. A secret of at least 32 characters is required. Test-only timeout and malformed simulation require DEMO_TEST_MODE=1 on the server.
