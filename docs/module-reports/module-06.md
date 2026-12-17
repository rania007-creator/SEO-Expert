# Module 6 — Keyword, Ranking and Opportunity Analysis

Date: 2026-12-17 · Branch: `feature/module-06-keywords`, merged into `main` · Requirements: FR-22, FR-23 (ranking part), FR-24 (provider part), FR-39 (ranking part) · UC-12 (keywords) · TC-22-style escaping.

## Scope delivered
- **M6.1 Data:** migration `2026_07_01_000001_create_keyword_tables` (`keywords`, `keyword_rankings`, `opportunities`), models `Keyword`, `KeywordRanking`, `Opportunity`, relation `Project::keywords()`.
- **M6.2 Ingestion:** `KeywordSyncService` (Search Console queries with at least `min_impressions` become keywords; 28-day and previous-28-day figures and best URL recomputed from `search_metrics`; the newest 500 by impressions are tracked, the rest start untracked), `KeywordManager` (manual add, bulk import with merge, tracking, tags, target URL, delete), `CsvKeywordParser` (1,000 rows / 1 MB, duplicates merged, invalid rows counted).
- **M6.3 Ranking history:** `RankingSnapshotService` (one row per tracked keyword and day with impressions; 90-day backfill, last 10 days re-written each run; idempotent).
- **M6.4 Detectors:** `QuickWinDetector`, `LowCtrDetector`, `TrendAnalyzer`, `CannibalizationDetector`, `TopRankBuckets`, `BenchmarkCtr`. Thresholds in `config/seo.php` (`keywords`): quick win 4 to 15 and at least 50 impressions, target position 3; low CTR below 0.5 x benchmark on page one; decline and rise 20 %; cannibalization at least 2 URLs with 30+ impressions each and none at 70 % or more.
- **M6.5 Scoring and storage:** `OpportunityScorer` (impact x confidence x ease exactly as guide section 6.4; confidence 0.65, or 0.85 when the URL is a crawled page; ease per type: low CTR easy, quick win / declining / rising medium, cannibalization hard), `OpportunityService`, `DetectOpportunitiesJob` (queue `sync`, no overlap, backoff 60/300 s) dispatched after every successful or partial Google sync and nightly by `keywords:refresh` (06:30).
- **M6.6 Intent:** `IntentClassifier` (Module 4) applied on creation; manual override and "use the automatic suggestion"; unclear intent is shown as "Not clear" (never guessed). The AI refinement hook is Module 8.
- **M6.7 Providers:** `KeywordDataProvider` contract, `SemrushProvider`, `AhrefsProvider`, `FakeKeywordDataProvider`, `KeywordProviderManager` (owner connects with an own key, stored encrypted in `integrations`), `KeywordMetricsService` + `EnrichKeywordsJob`. Without a provider volume and difficulty are null and the UI says "not available".
- **M6.8 UI:** the existing static frontend is connected (see below). **M6.9:** crawl page detail lists the page's keywords and opportunities; opportunities are stored for Module 8.
- Commands: `keywords:refresh`, `demo:seed-search-data {project}` (synthetic rows, refuses non-empty projects and production).
- Audit events: `keyword.added`, `keyword.updated`, `keyword.deleted`, `keyword.imported`, `keyword_provider.connected`, `keyword_provider.disconnected`.

## Update 2026-12-17: layout and PDF export
- **Layout (views only, no logic changed):** Overview cards are a 3-column grid (two rows of three; 2 columns on tablets, 1 on phones) and the two charts share the width equally. On the Keywords tab the filters became a labelled 4-column grid (search spans two columns), **Add keyword**, **Import CSV** and **Recalculate** moved to a right-aligned row above the filter card, and **Reset Filters** (search, intent, position, trend, tracking, tag, rows per page back to 10) sits at the bottom right of the card, in the style of Crawl & Audit. Files: `_overview`, `_keywords`, `_script` (`clearFilters`, `exportFile`) and `index.blade.php`.
- **Export menu:** the page header has an **Export** dropdown (Keywords tab only, same component pattern as Crawl & Audit) with **Export CSV** and **Export PDF**. Both use the current search, filters and sort. The header sits outside the Alpine scope, so it sends a `kw-export` window event that the keyword module answers.
- **PDF (backend addition, needed for the new option):** route `GET /projects/{project}/keywords/export/pdf` (`keywords.export.pdf`, throttle 10 per minute per user, project and route), `KeywordsController::exportPdf`, view `keywords/pdf.blade.php` (dompdf, landscape A4, filters shown, header row repeated). Same validation and `view` authorization as the CSV, so every member can export. Limited to the first 1,000 rows (`PDF_MAX_ROWS`); the note on the last page points to the CSV, which has everything. Volume and difficulty columns appear only when a provider supplied values. Test: `KeywordsHttpTest::test_export_pdf_downloads_for_every_member_and_rejects_bad_input`; the route is listed in the authorization-matrix coverage.

## Key design decisions and deviations
- **Windows end on the newest imported day**, not on today (Search Console is days late); the previous window is the 28 days before.
- **Table figures are always the last 28 days.** The static mock scaled them by the chosen date range, which would have invented numbers; the date range now only drives the charts.
- Tracked-keyword history is stored (`keyword_rankings`); an untracked keyword's detail chart is read straight from `search_metrics`. Days without impressions are gaps, never filled.
- The benchmark CTR curve is a tunable assumption (config), so "estimated gain" is an estimate and says so.
- Per the scorer formula medium-ease types rarely reach "high" priority; this follows the guide and is configurable (`seo.keywords.ease`, `seo.priority`).
- Sorting by `score` joins the highest open opportunity per keyword; filtering by tag uses `JSON_CONTAINS` (MySQL).
- Module 5 change (minimum): `SyncGoogleDataJob` dispatches `DetectOpportunitiesJob` after a successful or partial sync. The OAuth, token and sync code is untouched.

## Frontend reuse
All screens, partials, classes, charts (`google-explorer.js`) and the dialog layouts were kept. Changes: the static-preview panel and the "Not wired" tags (except "Create recommendation") were removed; `_script.blade.php` now loads data from the server (the filtering, sorting and paging code moved to the controller); small additions: "Recalculate" button, "Delete keyword", the provider connect dialog and the owner/refresh/disconnect line, "Not clear" intent label, a page-detail panel on the crawl page, and a short date-range note. No new styles or components.

## Tests (2026-12-17, `tools/test.ps1`, database `seo_expert_test`)
- Module 6 tests: `tests/Unit/Keywords/DetectorsTest` (11: curve, every detector boundary, trend math with zero/tiny/equal values, cannibalization, buckets, scorer hand calculations, CSV parser), `tests/Feature/Keywords/KeywordPipelineTest` (11), `KeywordPageDetailTest` (2), `KeywordsHttpTest` (27: filters, sort, search incl. `%`, `_` and SQL strings, pagination, CRUD with audit, import 1,000/1,001 rows, export CSV with formula neutralisation, export PDF, XSS, provider connect/encryption/quota/auth/disconnect, real clients with `Http::fake`, role matrix, cross-project isolation, guests, unverified project, bounded query count with 5,006 keywords). Fixture: `tests/Fixtures/keywords/expected-opportunities.json` (hand-verified).
- **Full suite (re-run 2026-12-17 after the layout and PDF changes): 1578 passed, 0 failed, 0 skipped, 0 errors (7,393 assertions, 349 s)**; Pint and PHPStan (Larastan) clean; `npm run build` succeeds.
- Script check: the rendered page's Alpine script passes `node --check`, and its state/getters/URLs were exercised in Node against stubbed endpoints.

## Not done / known limitations
- **M6.Q manual browser QA:** done by the project owner on 2026-12-17 (layout, export menu, dialogs). I did not see the results beyond the owner's confirmation.
- **Semrush and Ahrefs clients are untested against the live APIs** (documentation-based, `Http::fake()` only).
- **"Create recommendation"** is intentionally not wired: Module 8 does not exist yet (the dialog says so).
- `content_gap` opportunities (Module 7) and AI intent refinement (Module 8) are not part of this module.
- **M6.G:** committed, merged to `main` and pushed on 2026-12-17; no version tag was requested or created.
- Detection runs over the stored keyword table; very large projects (above `max_per_project` = 50,000 keywords) stop creating keywords.
- The dev database has not been migrated by this work; run `php artisan migrate` and optionally `php artisan demo:seed-search-data <project id>`.

## Overall progress: see PROGRESS.md | This module: 11/13 tasks (M6.Q and M6.G open)
