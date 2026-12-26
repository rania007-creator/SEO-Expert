# Module 12 — static frontend (SEO Dashboard and Report Generation)

> **Update 2026-12-26 — backend connected (branch `module/12-dashboard-reports`, not committed).** The pages now read real data: `SeoDashboardController` passes `$sd` (from `DashboardService`) and `ReportsController` passes `$rp`; the `$sd ??=` / `$rp ??=` lines, the preview panels, the demo switches and every `<x-google.not-wired>` tag were removed from these views. The preview controllers and `mock.php` files are kept (not deleted) but no route uses them. See `docs/module-reports/module-12.md`. The text below describes the earlier static frontend.

**Status: frontend only, sample data, not connected.** No `reports` or `dashboard_summaries` table, no `Report` model, `DashboardService`, `ReportBuilder`, PDF generation, `GenerateReportJob`, share-token logic, scheduler entry, email, `ExportService` or logo storage exists for Module 12. Nothing is aggregated, generated, stored, shared, scheduled or exported. The only backend additions are routing and view-rendering pieces:

- `routes/web.php`: `GET /projects/{project}/seo-dashboard` (`seo-dashboard.index`) and `GET /projects/{project}/reports` (`reports.index`) inside the existing project-scoped group (`project.member`, `project.current`) with `project.verified`; and the project-less entry routes `GET /seo-dashboard` (`seo-dashboard.overview`) and `GET /reports` (`reports.overview`).
- `app/Http/Controllers/Dashboard/SeoDashboardPreviewController.php` and `app/Http/Controllers/Reports/ReportsPreviewController.php`: `authorize('view', $project)` and render the view. No queries, no logic.
- `app/Http/Controllers/Integrations/ProjectEntryController.php`: two added methods (`seoDashboard()`, `reports()`) that call the existing `enter()`.
- `resources/views/layouts/sidebar.blade.php`: **SEO Dashboard** and **Reports** links in the SEO tools group (same target rules as the other tools).
- `tests/Feature/Projects/AuthorizationMatrixTest.php`: two rows (`seo-dashboard`, `reports`), same statuses as `competitors`.

The existing `/dashboard` route and `DashboardController` (the project list) are untouched; the sidebar item "Dashboard" still goes there. The new page is "SEO Dashboard".

## What exists
| File | Purpose |
|---|---|
| `resources/views/seo-dashboard/index.blade.php` | Page shell: preview panel (state, role), toolbar (date range, compare, refresh, export, create report), toast, "not available" dialog |
| `.../partials/_cards.blade.php` | Loading, error and new-project states; summary tiles; the five question cards: 1 health score (gauge, five groups, one not available), 2 organic performance (six KPIs with deltas, metric chips, trend chart, "view as a table" text alternative), 3 priority issues, 4 keyword overview (bar chart, quick wins), 5 recent activity |
| `.../partials/_script.blade.php` | Alpine logic (`seoDashboard`): range and comparison are computed in the browser from the sample daily series |
| `.../mock.php` | **All sample dashboard data** (the `$sd` array), 180 deterministic days |
| `resources/views/reports/index.blade.php` | Page shell: preview panel (state, role, "make the next report fail"), four tabs, toast |
| `.../partials/_create.blade.php` | Report builder: title, period preset or custom range, 11 sections, notes, validation, layout preview |
| `.../partials/_history.blade.php` | History table: status chips, search, sort, pagination, progress, download, share, regenerate, delete |
| `.../partials/_schedule.blade.php` | Weekly or monthly schedules, recipients (members who opted in), pause, resume, remove |
| `.../partials/_branding.blade.php` | Title, subtitle, prepared by, client, accent (design-system colours), logo (checked in the browser only), live cover preview |
| `.../partials/_dialogs.blade.php` | Layout preview drawer (cover, contents, summary, one block per section), share-link dialog, delete confirmation, "not available" dialog |
| `.../mock.php` | **All sample report data** (the `$rp` array) |
| `resources/js/google-explorer.js` | Reused Chart.js wrapper from Module 5 (unchanged) |

## What works in the browser (frontend only)
Dashboard: date range (7, 28, 90 days), compare with the previous period, metric switch, chart or table view, refresh, four preview states, four preview roles (the "Create a report" shortcut is hidden for editors and viewers). Reports: builder validation (title, period before today and at most 366 days, at least one section, notes length, at most two reports in progress); generation imitates `queued → generating → ready | failed` with a timer and a progress bar (a checkbox forces a failure to show the failure state); regenerate; delete with confirmation; share link create (1–90 days), copy and revoke; schedules with validation; branding with validation and logo type and size checks; layout preview built from fixed sentence templates (no AI). Roles: everyone can view and "download"; only owner and SEO manager can generate, share, regenerate, delete, schedule or save branding. All changes live in the browser tab and vanish on reload.

## Data shapes
`$sd`: `project`, `meta` (generated_at, data_through, latest_crawl, sources), `health` (score, previous, grade, `groups[]` with `available`, `history[]`), `daily[]` (date, clicks, impressions, ctr, position, users, sessions), `issues` (critical, important, opportunity, `top[]`), `keywords` (ranking, top3, top10, top20, improving, declining, `quick_wins[]`), `activity[]`, `summary[]`, `next_steps[]`.
`$rp`: `project`, `meta` (limits), `sections[]`, `statuses`, `members[]`, `facts`, `reports[]` (id, title, period_start, period_end, status, sections, pages, size_kb, by, created, error, notes, share, scheduled), `schedules[]`, `branding`.
When the backend exists the controller passes the same shapes as `$sd` and `$rp`; delete the `$sd ??= require ...` / `$rp ??= require ...` lines, the preview panels and the `<x-google.not-wired>` tags.

## Not wired (needs backend)
Dashboard aggregation and `dashboard_summaries`, chart endpoints, CSV export, report building, PDF generation, report download, share tokens (hashed, expiring, rate limited), schedules and emails, logo upload and storage, retention, audit events, the plan flag for hiding the SEO EXPERT credit. Note: the real branding accent is stored as a colour value; the preview offers the four design-system colours only (the project's design test forbids raw hex values in views).
