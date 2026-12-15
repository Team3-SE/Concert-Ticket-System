# k6 Performance Test Scripts (PERF-002 to PERF-009)

These scripts target the Concert Laravel application routes, not the mock `/api/events` or `/api/shows` API.

## Routes exercised

- `GET /concerts` returns the concert-list HTML page.
- `GET /concerts/{concertId}/seat-status` returns JSON with `zones`, `capacity`, `seats`, `occupied`, and `pending`.
- `GET /booking?concert_id={concertId}` renders the actual seat-map page.
- `POST /bookings` requires an authenticated USER session and a CSRF token. The request uses `concert_id`, `zone_id`, and `seats: ["A1"]`; successful creation returns `201`, and an unavailable seat returns `409`.

The seat-status route reports a zone summary; it is not a full list of all seats. `perf003.js` measures that JSON response, while `perf008.js` measures rendering the real booking page.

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

`perf004.js` intentionally contests 50 real seats; use at least 50 labels and 200 authenticated sessions. `perf009.js` needs 200 unique seats and 200 sessions so each VU can hold a different seat. The 400-VU and 1,000-VU profiles require 400 and 1,000 sessions respectively. Booking tests create pending bookings and hold seats for 10 minutes; reset disposable test data between runs.

## Scripts

- `perf002.js` - Concert list page and seat-status load (200 VUs).
- `perf003.js` - Seat-status JSON load (200 VUs).
- `perf004.js` - 200 authenticated VUs competing for 50 seats; `201` and business-conflict `409` are valid responses.
- `perf005.js` - Spike profile (20 -> 400 -> 20 VUs), with at most one booking attempt per VU.
- `perf006.js` - 30-minute endurance profile; each VU makes at most one booking attempt.
- `perf007.js` - Stress profile (200 -> 1,000 VUs), with at most one booking attempt per VU.
- `perf008.js` - Seat-map browser render with a 200-VU background load.
- `perf009.js` - Measures whether a held seat becomes available within 60 seconds after the 10-minute hold expires. The local scheduler must be running.
- `reports/` - Output directory for generated HTML and JSON reports.

## Run a test

```powershell
$env:K6_WEB_DASHBOARD = "true"
$env:K6_WEB_DASHBOARD_EXPORT = "reports/report_PERF-002_run1.html"
k6 run --summary-export=reports/summary_PERF-002_run1.json --out json=reports/raw_PERF-002_run1.json perf002.js
```

`perf008.js` uses the k6 browser module and needs a k6 build with browser support enabled. Test results are not populated in the Excel workbook automatically; record results only after an actual run.
