# Google integration (Module 5)

How SEO EXPERT connects to Google Search Console and Google Analytics 4, what it stores, and what the operator must set up.

## What is requested from Google
Only **read-only** access, exactly these two scopes (asserted by a test):
- `https://www.googleapis.com/auth/webmasters.readonly` — Search Console (required)
- `https://www.googleapis.com/auth/analytics.readonly` — Analytics 4 (optional; the connection works without it)

Parameters: `access_type=offline`, `prompt=consent`, `include_granted_scopes=true`. The app never writes to Google. If the person unticks the Analytics permission on Google's consent screen, Search Console still connects and Analytics stays off. No e-mail/profile scope is requested, so the page cannot show the Google account's e-mail address ("Connected on <date>" is shown instead).

## One-time setup (operator)
1. Google Cloud Console: create a project.
2. Enable **Google Search Console API**, **Google Analytics Data API** and **Google Analytics Admin API**.
3. OAuth consent screen: add the Google account(s) that will connect as **test users** while the app is in *Testing*.
4. Credentials: create an **OAuth client ID**, type *Web application*, redirect URI `http://localhost:8000/integrations/google/callback` (use your real HTTPS URL in production).
5. Put the values in `.env` (never commit them, never paste them into chat):
   ```
   GOOGLE_CLIENT_ID=...
   GOOGLE_CLIENT_SECRET=...
   GOOGLE_REDIRECT_URI="${APP_URL}/integrations/google/callback"
   ```
   If the redirect URI line is empty the app uses `route('google.callback')`. Without client ID and secret the "Connect Google" button explains that sign-in is not set up and sends nobody to Google.
6. Run `php artisan migrate` (new tables: `integrations`, `search_metrics`, `analytics_metrics`, `sync_runs`) and keep a queue worker on the `sync` queue (`composer dev` already does) plus the scheduler (`php artisan schedule:work`).

### The 7-day token caveat
While the consent screen is in **Testing** mode, Google expires refresh tokens after **7 days**. The next sync then fails with `invalid_grant`: the connection turns **Revoked**, syncing stops, the imported data stays, and the owner sees "Reconnect Google". Publishing the app (verification may be required for sensitive scopes) removes the 7-day limit.

## Who may do what
| Action | Role |
|---|---|
| View Google Data, reports, export CSV | every project member (verified project) |
| Sync now | owner, SEO manager (3 requests per 10 minutes per user and project) |
| Connect, reconnect, choose properties, refresh property list, disconnect | owner only |
Super Admins cannot open project routes (404). Everything is also enforced on the server, not only hidden in the UI.

## Flow
1. **Connect** (POST, CSRF-protected) -> Google. State = random single-use nonce stored in the cache for 10 minutes and bound to the user and the project.
2. **Callback** `/integrations/google/callback` checks the state (unknown, expired, reused, other user, or a user who is no longer owner = rejected, nothing stored), exchanges the code, stores the tokens **encrypted** (`encrypted:array` cast on `integrations.credentials`; hidden from serialisation), then lists the Search Console sites and GA4 properties.
3. **Properties**: the owner picks one Search Console property and optionally one GA4 property. The server refuses a property that is not in the account's list, whose permission level is below `siteRestrictedUser`, or that does not belong to the project domain (domain property, or a URL prefix on the domain or its sub-domains). Changing a property deletes the old property's data and resets its watermark (data of another website must never be mixed in) and queues a new import.
4. **Sync** (`SyncGoogleDataJob`, queue `sync`, `WithoutOverlapping` per integration, backoff 60/300/900/1800 s, 5 tries): first run backfills `seo.sync.backfill_days` (90, max 486 = 16 months); later runs start `overlap_days` (3) before the newest imported day; always up to *today - 2 days*; 7-day chunks; Search Console requests are paged with `startRow` (25,000 rows per request); rows are upserted in batches of 1,000 on the unique key, so overlaps update in place and a repeated run never duplicates. The watermark only advances after a whole chunk succeeded, so a failed chunk is retried by the next run. Every run is recorded in `sync_runs`.
5. **Scheduler**: `google:sync` daily at 05:00 queues one job per usable connection (30 s apart). Connections that are revoked, disconnected, without a property, or whose project is no longer verified are skipped (sync paused).
6. **Disconnect**: revokes the token at Google (best effort), deletes the credentials and the property choice, and keeps or deletes the imported rows as chosen in the confirm dialog.

## What is stored
| Table | Content |
|---|---|
| `integrations` | one row per project (provider `google_search_console` holds the connection): status (connected / error / revoked / disconnected), encrypted tokens, scopes, expiry, property ids, watermarks per source, last error, `meta.properties` (lists shown on the page), `meta.ga_property` |
| `search_metrics` | day, query, page, country (ISO-3), device, clicks, impressions, CTR (recomputed), position; unique on project+date+query_hash+page_hash+country+device+appearance. Search-appearance rows have an empty query/page and are excluded from totals |
| `analytics_metrics` | organic sessions, users, engaged sessions, engagement rate, key events by day for `kind` = `total`, `landing`, `source`, `channel` (channels = all channels, for context) |
| `sync_runs` | type (backfill / incremental / manual), range, chunks done/total, rows, status (queued / running / success / partial / failed), error |

Queries are lower-cased, trimmed and whitespace-collapsed; page URLs use the crawler's `UrlNormalizer` form so they join with `pages.url_hash`.

## Errors and quotas
401 refreshes the token once and retries; 403 is a permission error (connection status `error`, other source continues); 429 or a quota 403 keeps the finished chunks, records a *partial* run and releases the job for a delayed retry; 5xx and network errors are retried with backoff; payloads that are not JSON objects are an error, rows with the wrong shape are skipped. `invalid_grant` marks the integration **revoked** (audit event `integration.revoked`; Module 11 will render the alert). Error messages never contain tokens or Google's response bodies.

## Known limits and notes
- **Dates are Pacific Time** (Search Console) and the newest ~2 days are missing; the page says so.
- Search Console hides rare (anonymized) queries from the query dimension, so sums by query are below the totals shown in the Search Console website. Our totals add the rows that Google returns.
- The `searchAppearance` dimension cannot be combined with the others, so it is fetched with one request per day (best effort: a failure there does not fail the chunk).
- Google Analytics rows use `landingPage` as Google reports it (a path); they are not joined to crawled pages.
- Real Google calls are covered by automated tests with `Http::fake()` and JSON fixtures written in Google's documented shape (`tests/Fixtures/google`); they are **not captures of a live account**. A first connection with real credentials is the manual QA step (M5.Q).

## Keyword-data providers (Module 6)
Optional. The project owner pastes a Semrush or Ahrefs API key on the Keywords page ("Connect a provider"); the key is checked with one small request, stored encrypted in `integrations` (provider `semrush` or `ahrefs`, one per project) and never rendered, logged or returned. It adds search volume and difficulty for tracked keywords (up to 500 per run, refreshed after 7 days) and provider suggestions in the keyword detail. Without a provider these figures show "not available"; nothing is estimated. Quota (Semrush units, Ahrefs limits) and rejected keys are recorded on the connection (`last_error`, status `error` for a rejected key) and shown on the page; disconnecting removes the stored figures.

**Verification status:** the Semrush (`api.semrush.com`, `phrase_these`, `phrase_related`, `domain_organic`) and Ahrefs (`api.ahrefs.com/v3`, keywords-explorer, site-explorer) clients were written from the public API documentation and are tested with `Http::fake()` only. They have not been run against the live services; check the first real connection manually.

## AI provider (Module 8)
Optional and set by the operator, not by project members. `.env`: `LLM_DRIVER` (`openai` for OpenAI and compatible APIs, `anthropic`), `LLM_API_KEY`, `LLM_MODEL` (required), `LLM_BASE_URL` (https, optional), `LLM_MAX_RETRIES`, `LLM_TIMEOUT_SECONDS`, `LLM_DAILY_REQUEST_LIMIT` (per project and day, 0 switches AI off). The key is read from `.env` only and is never stored in the database, shown or logged. Without a driver and key (`LLM_DRIVER=fake` counts as none outside tests) the app still works: recommendations come from the audit rule catalog and content briefs from a template built from the project's own data, both labelled on the page. Only facts of the current project are sent (URLs, titles, headings, word counts, keyword figures, gap and competitor page titles); never credentials, tokens or team details. AI answers are validated against the supplied facts; anything that fails is replaced by the rule-based advice. The AI layer never calls the execution layer (architecture test). Requests run on the `ai` queue: `php artisan queue:work --queue=execution,ai,crawl,sync,reports,default`. Not yet verified against a live provider.
