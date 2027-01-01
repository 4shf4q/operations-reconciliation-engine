# API documentation

Endpoints are intended for local use only.

## Customer lookup

`GET /lookup.php?q=prefix`: local read-only customer prefix search, minimum three characters, at most 100 results, ordered by name and id. Invalid non-string or over-100-character input returns 400. Clients other than this computer get 403, and malformed UTF-8 gets 400.

## Simulated System B

`POST /remote.php` accepts local requests with X-API-Secret and JSON external_ref, idempotency_key, payload. A repeated identical key returns the same ID; a conflicting key or external reference returns 409. Authentication fails with 401. An invalid or oversized request (body over 16,384 bytes) returns 400. The worker retries 401, timeouts, server errors and malformed responses, up to five attempts; it marks 400 and 409 as failed at once. A secret of at least 32 characters is required. Test-only timeout and malformed simulation require DEMO_TEST_MODE=1 on the server.

Idempotency keys are case-sensitive after migration 005. Distinct keys still cannot reuse a conflicting external reference.

The demo API secret was rotated locally during Phase E; it is not recorded in the repository. Sync attempts retain HTTP status when available, not response bodies or secrets. Stale worker results are superseded.

## Browser screens

Browser screens accept requests only from this computer. The old report address /index.php?status=... redirects to /collections.php, which also serves the CSV with export=csv. Actions are POST requests to /sync.php (enqueue, requeue) and /reconciliation.php (import, match). They need a signed-in session and a form token; a missing token or sign-in returns 403, an unknown action 400. This session is separate from the X-API-Secret header of /remote.php.
