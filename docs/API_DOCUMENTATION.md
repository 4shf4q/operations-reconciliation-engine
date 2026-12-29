# API documentation

Endpoints are intended for local use only.

GET /lookup.php?q=prefix: local read-only customer prefix search, minimum three characters, at most 100 results, ordered by name and id. Invalid non-string or over-100-character input returns 400.

POST /remote.php accepts local requests with X-API-Secret and JSON external_ref, idempotency_key, payload. A repeated identical key returns the same ID; a conflicting key or external reference returns 409. Authentication fails with 401. An invalid or oversized request (body over 16,384 bytes) returns 400. The worker retries 401, timeouts, server errors and malformed responses, up to five attempts; it marks 400 and 409 as failed at once. A secret of at least 32 characters is required. Test-only timeout and malformed simulation require DEMO_TEST_MODE=1 on the server.
