# Module 5 — static frontend (Google Search Console and Analytics)

**Status: frontend only, sample data, not connected.** No model, migration, service or job exists for Module 5, and the only controller is the sample-data `GooglePreviewController`. The only backend change, approved by the owner, is one read-only preview route in `routes/web.php`: `GET /projects/{project}/google` (`google.index`, invokable `GooglePreviewController`, project members of verified projects only, route-cache safe). The sidebar has a **Google Data** link (`resources/views/layouts/sidebar.blade.php`) that opens this page for the current (or only) project, or the project list when none is selected.

## What exists
| File | Purpose |
|---|---|
| `resources/views/integrations/google/index.blade.php` | Page shell: header, preview panel, tabs (Search Console / Analytics / Connection), "not available yet" dialog |
| `.../partials/_search.blade.php` | Performance explorer: KPI cards with deltas, Chart.js time series, Queries / Pages / Countries / Devices / Search appearance tables (sort, filter, paginate), pages-with-impressions-and-crawl-problems panel (M5.9) |
| `.../partials/_analytics.blade.php` | Organic users/sessions/engagement/conversions, chart, channels, landing pages, sources; explanation when no GA4 property |
| `.../partials/_connection.blade.php` | Connection status, property selection with mismatch/permission warnings (M5.4), sync history, disconnect dialog with keep/delete choice |
| `.../partials/_controls.blade.php`, `_states.blade.php`, `_script.blade.php` | Date-range + compare controls, empty/revoked states, Alpine logic |
| `.../mock.php` | **All sample data.** Returns the `$google` array |
| `resources/views/components/google/*` | `not-wired` tag, `chart`, `page-metrics` (page-detail panel, M5.9) |
| `resources/js/google-explorer.js` | Chart.js wrapper (theme-aware); added as an extra entry in `vite.config.js` |

## What works in the browser (frontend only)
Date range (7/28/90/custom, validated) and compare-to-previous-period maths, KPI deltas, chart, tab switching, filtering, sorting, pagination, property selection and its warnings, role-based show/hide, light and dark theme, and the preview panel that switches between not connected / no property / no data / syncing / connected / revoked.

## What is NOT wired (marked "Not wired", opens a dialog saying nothing happened)
Connect Google, Reconnect, Sync now, Disconnect (confirm dialog works, the action does not), Save properties, Export CSV, page-detail links. Row figures are scaled from 28-day sample values, the charts are generated sample series.

## Backend contract needed to connect it later
Pass `$google` with the same shape as `mock.php` (or fetch the same JSON): `project`, `meta{latest_date}`, `connection`, `properties{gsc[],ga4[]}`, `sync_runs[]`, `search{daily[], queries[], pages[], countries[], devices[], appearance[]}`, `analytics{daily[], landing_pages[], sources[], channels[]}`, `crawl_join[]`, `page_detail`. Today the client filters by date and aggregates; the spec asks for server-aggregated JSON endpoints, so `kpi`, `chartConfig`, `dimRows` and `gaRows` in `_script.blade.php` should then call those endpoints. Then: add routes, remove the `$google ??=` line, the preview panel and the `<x-google.not-wired>` tags, replace the `notWired(...)` calls with real forms/requests.
