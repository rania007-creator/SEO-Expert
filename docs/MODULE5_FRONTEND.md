# Module 5 — Google Search Console and Analytics (frontend notes)

**Status: connected to the backend (2026-12-16).** The static preview described in earlier versions of this file is gone: `GooglePreviewController` was replaced by `GoogleController` / `GoogleConnectionController` (see `docs/INTEGRATIONS.md` and `docs/module-reports/module-05.md`). The layout, components and look of the screens were kept.

## Files
| File | Purpose |
|---|---|
| `resources/views/integrations/google/index.blade.php` | Page shell: header, section tabs (Search Console / Analytics / Connection) |
| `.../partials/_search.blade.php` | Performance explorer: KPI cards with deltas, Chart.js series, Queries / Pages / Countries / Devices / Search appearance tables, CSV export link, pages with impressions and crawl problems |
| `.../partials/_analytics.blade.php` | Organic users/sessions/engagement/conversions, chart, channels, landing pages, sources; explanation when there is no Analytics data |
| `.../partials/_connection.blade.php` | Connection state, property selection with warnings, Sync now, sync history and progress, disconnect dialog (real forms) |
| `.../partials/_controls.blade.php`, `_states.blade.php`, `_script.blade.php` | Date range + compare, empty/revoked states, Alpine logic |
| `resources/views/components/google/*` | `chart`, `page-metrics` (used on the crawl page detail); `not-wired` is unused and kept |
| `resources/js/google-explorer.js` | Chart.js wrapper (theme-aware) |
| `resources/views/integrations/google/mock.php` | Former sample data; no longer read by anything |

## How the page gets its data
- `GooglePageData` builds `$google` (state, role flags, connection, property lists, sync history and progress, crawl-problem list, endpoint URLs). States: `not_connected`, `needs_property`, `syncing`, `no_data`, `connected`, `syncing_data`, `revoked`.
- The browser does not aggregate: `_script.blade.php` fetches `google.data` (totals, daily series, previous period), `google.rows` (sorted, filtered, paged table) and `google.status` (progress polling every 4 s while a sync runs; the page reloads when it ends).
- Actions are normal forms (connect, sync, save properties, refresh list, disconnect) with CSRF; the server re-checks every role.
