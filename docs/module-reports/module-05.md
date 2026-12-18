# Module 5 — Google Search Console and Analytics Integration

Date: 2026-12-16 · Branch: `main` (uncommitted at the time of writing) · Requirements: FR-19, FR-20, FR-21 · UC-04 · TC-11, TC-24.

## What was built
- **Data (M5.1):** migration `2026_06_01_000001_create_google_integration_tables` (`integrations` with encrypted credentials, `search_metrics`, `analytics_metrics`, `sync_runs`), models `Integration`, `SyncRun`, `SearchMetric`, `AnalyticsMetric`.
- **OAuth (M5.2):** `GoogleOAuthService`, `GoogleConnectionController` (connect POST, callback, properties, refresh, sync, disconnect). Owner only, verified projects only, single-use 10-minute state bound to user and project, read-only scopes, denial and missing-scope handling, audit events.
- **Tokens (M5.3):** `TokenManager` (refresh under a cache lock with a 120 s safety margin, `invalid_grant` -> revoked, audit event), disconnect with Google revocation (best effort) and keep/delete choice.
- **Properties (M5.4):** `GoogleIntegrationService` lists and stores properties, refuses unlisted, low-permission and other-domain properties on the server (the UI warnings use the same flags).
- **Clients (M5.5):** contracts `GoogleSearchConsole` / `GoogleAnalytics`, `HttpSearchConsoleClient`, `HttpAnalyticsClient` (shared `GoogleHttp`: 401 refresh once, 403, 429/quota, 5xx backoff, malformed payloads), in-memory `FakeSearchConsole` / `FakeAnalytics` bound in the testing environment.
- **Normalizers (M5.6):** `MetricNormalizer` (query/URL/country/device/date, CTR recomputed, colliding keys merged).
- **Sync (M5.7):** `SyncWindow` (backfill, overlap, lag, chunks), `GoogleSyncService` (paged fetch, batched upserts, watermarks, run records, partial failure), `SyncGoogleDataJob` (queue `sync`, no overlap, backoff, failure reason), command `google:sync` scheduled daily, "Sync now" with a per-user/project rate limit.
- **Explorer (M5.8):** `GoogleController` + `SearchExplorer` / `AnalyticsExplorer` — server-aggregated KPIs, daily series, previous-period compare, sorted/filtered/paged tables for queries, pages, countries, devices, search appearance, Analytics landing pages/sources/channels, CSV export (formula-safe).
- **Crawl join (M5.9):** pages report links to the crawl page detail and flags crawl problems; "Pages with impressions and crawl problems" list; search panel on the existing crawl page detail (`crawls/page.blade.php`, one `@if` block; `PageController` passes `$searchMetrics`).
- **Docs (M5.10, M5.D):** `docs/INTEGRATIONS.md`, `docs/MODULE5_FRONTEND.md`, README, TRACEABILITY.

## Frontend reuse
The existing static frontend was kept. Changes were limited to wiring: `index.blade.php` (preview panel and "not available" dialog removed), `_script.blade.php` (aggregation moved to server endpoints, same getters/markup), `_connection.blade.php` (real forms for connect, reconnect, sync, save, refresh, disconnect; one "Refresh list" button added), `_search.blade.php` (server paging, real export link and page-detail links), `_analytics.blade.php`, `_states.blade.php`, `_controls.blade.php`. No new design elements except the "Refresh list" button and the sync progress bar (existing component styles). `mock.php` and the `x-google.not-wired` component are no longer used and were left in place.

## Test results (2026-12-16)
Run with `tools/test.ps1` against `seo_expert_test`. Module 5 tests: `tests/Unit/Google` (MetricNormalizer, SyncWindow), `tests/Feature/Google` (GoogleSyncTest, GoogleOAuthAndTokenTest, GoogleClientsTest, GoogleExplorerTest, GoogleConnectionTest). **93 Module 5 tests** (16 unit + 77 feature). Full suite on 2026-12-16: **1528 passed**, 6956 assertions, 0 failed, 0 skipped (before Module 5: 1435). Pint and PHPStan clean, `npm run build` OK.

Coverage of the guide's test list: TC-11 (connect, select property, backfill count, second sync adds only new days, no duplicates, overlap updates, >page-size paging, quota -> delayed retry, revoked token, disconnect, wrong-property warning, GA import, explorer aggregates against hand-computed sums, compare maths); TC-24 and security (raw column is ciphertext, credentials absent from serialisation, pages, JSON endpoints and logs, state tamper/expiry/reuse/wrong user, owner-only connect/disconnect, foreign project 404, exact scope list); queue (sync queue, backoff, `WithoutOverlapping`, failure recorded); edge (emoji/unicode queries, very long query, duplicate keys, invalid dates, empty property, unverified project pauses sync).

## Incident during this work
A stray `php artisan test` run from the Bash tool used the exported development environment and ran `RefreshDatabase` on the **development** database `seo_expert` (it only held the seeded demo data). It was restored with `php artisan db:seed` (5 users, 2 projects, 4 plans, alert/problem/invitation rows match the binlog). Lost: 6 audit-log rows and browser sessions (sign in again). Tests must be run only through `tools/test.ps1`.

## Open points
- **M5.Q:** done by the project owner (reported 2026-12-17: OAuth, property selection, sync and the pages checked in the browser against a real Google account). Claude did not witness it; the earlier limits below were true when written. Original note: not done. No real Google account/credentials were used, so the real API clients are verified against `Http::fake()` fixtures only; the page was not checked in a browser (responsive/dark theme); the inline Alpine script passes `node --check` and the rendered markup is covered by feature tests.
- **M5.G:** done 2026-12-17: full suite 1578 passed (7393 assertions), Pint and PHPStan clean; merged to `main`; tag `module-05-complete`.
- The development database was migrated by the stray run (new Module 5 tables exist there); on other machines run `php artisan migrate`.
- Account e-mail is not shown (no e-mail scope requested). Project alerts are Module 11: a revoked connection is recorded in `integrations`, the audit log and on the page only.
- The audit "orphan / not indexed" views were not changed; the join is shown on the Google page and the crawl page detail.

## First real connection (2026-12-16)
OAuth, redirect URI and TLS were fixed in turn (an unresolved `${APP_URL}` placeholder from a shell variable, and a missing CA bundle: `storage/certs/cacert.pem`, set as `curl.cainfo` / `openssl.cafile` in the PHP `php.ini`). The connection then succeeded (status connected, both read-only scopes granted), but Google returned **no Search Console sites and no GA4 properties** for that account (`/webmasters/v3/sites` and Admin `accountSummaries` both empty). With nothing to choose, no property can be saved, so Sync now stays off and the Search/Analytics tabs show the "open the connection page" state: this is the designed behaviour, not a bug. Read-only scopes are sufficient. Wording on the Connection tab was improved to say exactly this. To proceed: add the project's website as a Search Console property with the same Google account (and a GA4 property if wanted), then press Refresh list.
