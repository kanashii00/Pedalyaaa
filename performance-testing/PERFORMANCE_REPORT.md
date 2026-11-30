# Pedalya performance test report

Original test date: 14 October 2026 (Asia/Singapore)
Follow-up asset test: 24 November 2026 (Asia/Singapore), isolated local SQLite database
Original application: local Laravel server at `http://127.0.0.1:8000`; follow-up isolated server: `http://127.0.0.1:8011`
Host: `MSI`, Windows local PC; AMD Ryzen 7 7730U (8 cores / 16 logical processors), 15.38 GB RAM

## Results

| Test ID | Users / devices | Duration | Average (ms) | p95 (ms) | Slowest (ms) | Error rate (%) | Server used (CPU, RAM, host) |
| --- | --- | --- | ---: | ---: | ---: | ---: | --- |
| PT-001 | 1 authorised admin user | One dashboard load | 4,877* | N/A (one sample) | 4,877* | N/A | Local Windows PC; Ryzen 7 7730U (8C/16T), 15.38 GB RAM; `MSI` |
| PT-002 | 10 virtual users | 3 min 7.3 sec total | 6,780 | 11,590 | 12,630 | 0.00% | Local Windows PC; CPU/RAM not recorded for this preserved prior run |
| PT-003 | 10 virtual users; one dedicated rider test account | 3 min | 8,431 | 10,007 | 10,127 | 0.00% | Local Windows PC; Ryzen 7 7730U (8C/16T), 15.38 GB RAM; `MSI` |
| PT-004 | 2 simulated IoT devices (doubled from 1) | 3 min | 1,301 | 3,514 | 8,362 | 0.00% | Local Windows PC; Ryzen 7 7730U (8C/16T), 15.38 GB RAM; `MSI` |
| PT-005 | 1 physical ESP32 device | Not measured | Not measured | N/A | Not measured | Not measured | Physical sensor-to-screen observation was not available in this session |
| PT-006 | N/A — no AI model | N/A | N/A | N/A | N/A | N/A | N/A |

\* PT-001 average and slowest are Chrome Navigation Timing `duration`, not an HTTP-load-test aggregate. Chrome recorded **LCP: 5,980 ms**, DOM content loaded at 4,811 ms, and navigation/load completion at 4,877 ms. LCP is reported separately because it is not equivalent to HTTP response duration.

## Test evidence and method

### PT-001 — browser dashboard load

`chrome-dashboard-metrics.mjs` launched headless Chrome, authenticated as the authorised local admin account, waited for `/admin/dashboard`, and read Navigation Timing plus Largest Contentful Paint through Chrome DevTools Protocol. The result is saved in `evidence/pt001-chrome-metrics.json`.

### PT-002 — preserved result

The figures in the brief were retained verbatim. They were not rerun or replaced.

### PT-003 — real login flow

`k6-login.js` first loads `/login` to obtain its CSRF token and session cookie, then submits the real `POST /login` flow for each virtual user. It does not treat a `GET /login` as a successful login. The dedicated local rider account is `performance.login@pedalya.test`; no password, cookie, session token, or API key is recorded in the evidence.

The run made 10 login submissions: 10 redirects after valid credentials, 0 failed login checks, and 0 failed HTTP requests. Table timings use the custom `login_request_duration` metric, which covers only the login POST rather than its preparatory GET.

### PT-004 — IoT HTTP heartbeat load

The firmware and Laravel routes use authenticated HTTP `POST /api/iot/heartbeat`, not MQTT. `k6-iot-heartbeat.js` sends a supported JSON heartbeat with the configured device key supplied only at execution time. It uses bicycle 6, already in maintenance, and labels the `device_id` values as simulated.

| Run | Simulated devices | Requests | Successful | Failed | Average (ms) | p95 (ms) | Maximum (ms) |
| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| Baseline | 1 | 29 | 29 | 0 | 1,297 | 3,353 | 6,693 |
| Doubled (table result) | 2 | 58 | 58 | 0 | 1,301 | 3,514 | 8,362 |

These are API simulations, not evidence that multiple physical ESP32 units were attached.

### PT-005 — sensor to dashboard

Not measured. A physical ESP32 and a direct visual observation of the dashboard were not available to establish sensor-transmission-to-screen timing. The PT-004 heartbeats demonstrate only simulated API processing and must not be substituted for physical sensor-to-screen latency.

To complete PT-005, connect one ESP32 configured for the local server, transmit 10 timestamped heartbeat/sensor readings, record each transmission time, and record the moment the matching `last_heartbeat` or telemetry value becomes visible on Admin → Monitoring. Store the 10 delays, their average, and their maximum as separate evidence.

### PT-007 - dashboard asset follow-up

The Rider dashboard was measured once before and once after resizing the existing PNG assets, using separate fresh Chrome profiles against the isolated local SQLite test database. The Admin dashboard was measured once after the change. These are local single-run observations, not production measurements or a statistically controlled timing comparison.

| Page / state | Navigation duration (ms) | LCP (ms) | Response start (ms) | Browser transfer (bytes) |
| --- | ---: | ---: | ---: | ---: |
| Rider, before | 4,180 | 4,128 | 3,602 | 2,961,420 |
| Rider, after | 3,363 | 3,400 | 2,944 | 730,363 |
| Admin, after | 4,027 | 4,880 | 3,260 | 394,258 |

The Rider transfer fell by 2,231,057 bytes (75.3%). `BIKE.png` was reduced from 2,127,685 to 211,274 bytes (90.1%); `Logo.png` was reduced from 411,767 to 97,121 bytes (76.4%). Their existing paths and component markup were unchanged. At the largest observed image sizes, rendered comparisons against the originals had mean visible RGB differences of 0.32/255 for the bicycle and 0.75/255 for the logo.

The timing change is directional only: one before/after sample cannot separate image effects from server warm-up and local run variability. Both measured post-change dashboard LCP values remain above the guide's 2.5-second target. The slowest observed asynchronous dashboard requests were `/rider/notifications/unread-count` at 1,279 ms and `/admin/rentals/feed` at 1,259 ms; browser timings alone do not show that either request blocks LCP.

### PT-008 - loading-state and duplicate-request verification

Fresh-profile Chrome checks after the UI changes recorded zero initial `/notifications/unread-count` requests on both dashboards; the server-rendered badge value is used while the existing live updates and 30-second refresh remain enabled. The Admin chart placeholders had cleared by the 2.5-second post-navigation check. The Rider map placeholder was still visible at 2.5 seconds and had cleared by the 12-second check after the map emitted its load event.

These are functional observations from one isolated local run, not production timings. The sampled LCP remained above target: 5,496 ms for Admin and 3,444 ms for Rider. This does not establish a timing improvement; the main dashboard response time still needs server-side profiling.

## Evidence files

- `evidence/pt007-rider-before-assets.json`, `evidence/pt007-rider-after-assets.json`, and `evidence/pt007-admin-after-assets.json` — dashboard navigation and resource timing.
- `evidence/pt008-admin-ui.json`, `evidence/pt008-rider-ui.json`, and `evidence/pt008-rider-map-loaded.json` — loading-state and initial notification-request verification.
- `evidence/pt001-chrome-metrics.json` — Chrome LCP and navigation timing.
- `evidence/pt003-k6-login-summary.json` — k6 login metric summary.
- `evidence/pt003-k6-login-console.txt` — k6 console summary.
- `evidence/pt004-1vu-summary.json` and `evidence/pt004-1vu-console.txt` — baseline IoT run.
- `evidence/pt004-2vu-summary.json` and `evidence/pt004-2vu-console.txt` — doubled IoT run.
- `k6-login.js`, `k6-iot-heartbeat.js`, `chrome-dashboard-metrics.mjs`, `prepare-login-account.php`, and `run-iot-k6.php` — reproducible test tooling.

### PT-009 - server-side dashboard and live-feed optimization

A read-only browser trace of the authenticated production Admin dashboard on 30 November showed repeated dashboard HTML fetches taking about 45-48 seconds, rental-feed requests taking about 8.8-10.2 seconds, and unread-count requests taking about 2.4-3.8 seconds. These are observations from one browser session, not a load test or post-change production measurements.

The dashboard statistics path previously issued 72 database statements: monthly charts queried each of 12 months separately, weekly rentals queried each of seven days separately, and incident trends queried each month separately, in addition to the dashboard counters. The statistics now use six aggregate queries, verified by a query-budget test. The live feed combines its rental aggregates and bicycle counts into two queries, selects only the fields needed for pending-return events, and is verified at five database queries when there are no pending-return rows (including the lifecycle checks).

The feed also previously included the current server time and the maximum bicycle update timestamp in the snapshot compared by the live-sync client. Those values changed even when the dashboard's visible rental data had not, causing unnecessary HTML fetches during polling and on telemetry-only updates. The response now omits the unused server-time field and versions bicycle changes using inventory totals and availability instead of heartbeat/update timestamps. Tests verify telemetry-only updates do not change the feed version, while inventory changes still do.

Composite rental indexes were added for lifecycle lookups by status and expected-end/return-deadline time. No view, JavaScript, or other component source was modified, and no new loading UI was introduced. These code changes have not been deployed; production timing must be measured again after deployment before claiming end-to-end improvement.

## Assessment

- PT-001 does **not** meet the guide's 2.5-second page-load target: LCP was 5,980 ms.
- PT-002 does **not** meet the guide's p95-under-2-second target: p95 was 11,590 ms. Its 0% error rate meets the under-1% error target.
- PT-003 does **not** meet the guide's p95-under-2-second target: p95 was 10,007 ms. All 10 valid login submissions succeeded and the 0% error rate meets the no-failed-logins objective.
- PT-004 meets the guide's loss/error criterion for this simulation: 58 of 58 doubled-load heartbeats were successful (0% HTTP error rate). Its p95 is 3,514 ms and should be monitored against any project-specific IoT latency target.
- PT-005 remains incomplete until physical sensor-to-screen timing is observed. PT-006 is correctly N/A because there is no prediction model.
- PT-007 confirms a large static-transfer reduction, but both measured post-change LCP values still exceed 2.5 seconds.
- PT-008 confirms that chart/map placeholders clear and the duplicate initial unread-count request is skipped, while the 2.5-second LCP objective remains unmet.
- PT-009 reduces dashboard and live-feed database round trips in code and removes a false-positive live-refresh trigger; it does not yet establish a production timing improvement.

## Evidence-based recommendations

1. Re-measure authenticated dashboard, live-feed, and login requests after deployment to confirm database round-trip reductions translate into lower response times. Profile the remaining slow paths before further query or cache changes.
2. Inspect the login path's audit-log write and session regeneration under concurrent requests; preserve both security controls, but measure their database queries and add suitable indexes if the profiler identifies them as slow.
3. Keep the image-size gains, profile the remaining dashboard requests, and defer non-critical scripts only where measurement shows they delay rendering. Re-run PT-001 in fresh browser profiles and compare LCP, not merely HTTP duration.
4. Keep the IoT heartbeat interval and production device count configurable. Re-run both the expected-device and 2×-device tests against the deployed environment before UAT, then compare database write latency and error rate.
