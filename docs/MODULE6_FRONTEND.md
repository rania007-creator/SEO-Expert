# Module 6 — static frontend (Keywords, Rankings and Opportunities)

> **Update 2026-12-17: the backend is built and connected.** The page is served by `KeywordsController` (the preview controller and `mock.php` were removed); everything below that says "sample data", "not wired" or "browser only" is historical, except that "Create recommendation" still waits for Module 8. The current contract, services and tests are in `docs/module-reports/module-06.md` and `docs/ARCHITECTURE.md`. The page receives `$kw` from `KeywordExplorer::page()`; keywords, overview, opportunities and detail come from JSON endpoints under `/projects/{project}/keywords/*`.

**Status: frontend only, sample data, not connected.** No model, migration, service, job or detector exists for Module 6. The only backend additions, approved by the owner, are one read-only preview route and its invokable controller:

- `routes/web.php`: `GET /projects/{project}/keywords` (`keywords.index`), inside the existing project-scoped group, with `project.verified` (same as `google.index`).
- `app/Http/Controllers/Keywords/KeywordsPreviewController.php`: `authorize('view', $project)` and renders the view. No queries.
- `tests/Feature/Projects/AuthorizationMatrixTest.php`: one `keywords` row (same statuses as `google`) because that test requires every `{project}` route to be listed.

Entry pages (owner-approved): `GET /google` (`google.overview`) and `GET /keywords` (`keywords.overview`), served by `ProjectEntryController`, are the project-less targets of the Google Data and Keywords sidebar links. One or the current project: redirect to its page; none: an access empty state on the page; several and none selected: a picker. Only `Project::visibleTo` projects are used, so pending invitations never count. A Super Admin's sidebar link still goes to the project list.

A **Keywords** sidebar link (`resources/views/layouts/sidebar.blade.php`) opens the page for the current (or only) project, or the project list when none is selected.

## What exists
| File | Purpose |
|---|---|
| `resources/views/keywords/index.blade.php` | Page shell: header, preview panel, tabs, empty states, toast |
| `.../partials/_overview.blade.php` | KPI cards (ranking, Top 3/10/20, improving, declining), trend and distribution charts, biggest movers, top opportunities |
| `.../partials/_keywords.blade.php` | Keyword table: search, intent / position / trend / tracking / tag filters, sort, pagination, sparkline, add / import / export |
| `.../partials/_opportunities.blade.php` | Tabs per type (quick win, low CTR, declining, rising, cannibalization), priority filter, evidence, estimated gain, score |
| `.../partials/_dialogs.blade.php` | Keyword detail drawer, add keyword, CSV import, "not available yet" dialog |
| `.../partials/_controls.blade.php`, `_script.blade.php` | Date range, Alpine logic |
| `.../mock.php` | **All sample data** (the `$kw` array). Opportunities are derived there with the M6.4 thresholds |
| `resources/js/google-explorer.js` | Reused Chart.js wrapper from Module 5 (unchanged) |

## What works in the browser (frontend only)
Tabs, date range (7/28/90), search, filters, sorting, pagination, keyword detail with history chart, ranking URLs and related keywords, manual intent override, track/untrack, tags, add keyword (validated, duplicates rejected), CSV import (file or paste, 1,000 rows / 1 MB cap, duplicates merged, invalid rows skipped), opportunity tabs/evidence, role-based show/hide, light and dark theme. Edits live in the tab and vanish on reload.

## What is NOT wired (marked "Not wired", opens a dialog saying nothing happened)
Export CSV, Connect a keyword-data provider, Create recommendation (Module 8). Volume and difficulty are hidden and shown as "not available" unless the preview switch says a provider is connected (spec: no invented numbers).

## Backend contract needed to connect it later
Pass `$kw` with the shape of `mock.php`: `project`, `meta{latest_date,days,window}`, `config`, `intents`, `keywords[]{id,query,intent,intent_manual,volume,difficulty,position,prev_position,clicks,impressions,prev_clicks,prev_impressions,url,urls[],tracked,tags[],source,positions[],clicks_daily[],related[]}`, `opportunities[]{id,type,keyword_id,query,url,gain,score,priority,evidence,action}`. Then replace the `$kw ??=` line, the preview panel, `<x-google.not-wired>` tags and the `notWired(...)` calls with real routes; table filtering/sorting/pagination should move server-side (the spec asks for it).
