# k6 Performance Test Scripts (PERF-001 to PERF-007)

These scripts target the Concert Laravel application routes, not the mock `/api/events` or `/api/shows` API.

## Routes exercised

- `GET /concerts` returns the concert-list HTML page.
- `GET /concerts/{concertId}/seat-status` returns JSON with `zones`, `capacity`, `seats`, `occupied`, and `pending`.
- `GET /booking?concert_id={concertId}` renders the actual seat-map page.
- `POST /bookings` requires an authenticated USER session and a CSRF token. The request uses `concert_id`, `zone_id`, and `seats: ["A1"]`; successful creation returns `201`, and an unavailable seat returns `409`.

The seat-status route reports a zone summary; it is not a full list of all seats. `perf001.js`, `perf003.js`, and `perf005.js` measure that JSON response, while `perf002.js` measures rendering the real booking page.

## Local-only and high-load safeguards

The scripts reject non-loopback `BASE_URL` values. The default is `http://127.0.0.1:8080`, matching the Concert project's default local web port. Any profile above 10 VUs also requires the explicit `K6_ALLOW_HIGH_LOAD=true` opt-in. Run high-load profiles only against a local test instance with disposable data and adequate resources.

Before running a script, provide values from the local test database:

- `CONCERT_ID`: numeric Concert ID.
- `ZONE_ID`: numeric zone ID belonging to that concert.
- `SEAT_LABELS`: comma-separated, unique seat labels from that zone, for example `A1,A2,A3`.
- `K6_SESSIONS`: JSON array of authenticated test sessions, each with a `cookieHeader` and its matching `csrfToken`. Provide at least as many sessions as the script's maximum VUs when it creates bookings. Do not commit session cookies or tokens.

Example PowerShell setup (replace placeholders with local test values):

```powershell
$env:BASE_URL = "http://127.0.0.1:8080"
$env:CONCERT_ID = "123"
$env:ZONE_ID = "456"
$env:SEAT_LABELS = "A1,A2,A3"
$env:K6_SESSIONS = '[{"cookieHeader":"concert_session=REPLACE_WITH_LOCAL_SESSION","csrfToken":"REPLACE_WITH_MATCHING_CSRF_TOKEN"}]'
$env:K6_ALLOW_HIGH_LOAD = "true"
```

Use a concert with a 15,000-seat map for PERF-001 through PERF-005. PERF-004 needs at least 50 available labels and 200 authenticated sessions. PERF-006 needs 200 unique seats and sessions; PERF-007 needs 3,000 of each. The committed user list has only 200 accounts, so provision additional disposable USER accounts and regenerate `k6-sessions.json` before PERF-007. Booking tests create pending bookings and hold seats for 10 minutes; reset disposable test data between runs.

## Scripts

- `perf001.js` - PERF-001: concert list and seat-status load at 200 VUs.
- `perf002.js` - PERF-002: browser seat-map render with a 200-VU background load.
- `perf003.js` - PERF-003: seat-status API spike profile (20 -> 400 -> 20 VUs).
- `perf004.js` - PERF-004: 30-minute browse, seat-status, and bounded booking soak test.
- `perf005.js` - PERF-005: seat-status API stress profile (200 -> 1,000 VUs) and recovery period.
- `perf006.js` - PERF-006: 200 independent held seats must be released within 60 seconds; the scheduler must run.
- `perf007.js` - PERF-007: the same release measurement at 500 -> 1,000 -> 2,000 -> 3,000 held seats.

`perf008.js` and `perf009.js` are retained only for historical report reproducibility. Do not use them for the renumbered specification.
- `reports/` - Output directory for generated HTML and JSON reports.

## Run a test

```powershell
$env:K6_WEB_DASHBOARD = "true"
$env:K6_WEB_DASHBOARD_EXPORT = "reports/report_PERF-001_run1.html"
k6 run --summary-export=reports/summary_PERF-001_run1.json --out json=reports/raw_PERF-001_run1.json perf001.js
```

`perf002.js` uses the k6 browser module and needs a k6 build with browser support enabled. Test results are not populated in the Excel workbook automatically; record results only after an actual run.
