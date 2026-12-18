# Module 7 — static frontend (Competitors and Content Gap Analysis)

**Status (2026-12-18): connected to the Module 7 backend.** This file started as the description of the static frontend (2026-12-12); the sections below that talk about sample data describe the original state and are kept for history. What is real now, the backend design, tests and limits are in `docs/module-reports/module-07.md`. In short:

- `GET /projects/{project}/competitors` is served by `App\Http\Controllers\Competitors\CompetitorsController`, which passes the `$cp` array built by `CompetitorExplorer` (same shape as the old `mock.php`, plus `meta.provider`, `meta.can_manage`, `meta.busy`, `meta.has_crawl`). `CompetitorsPreviewController` and `resources/views/competitors/mock.php` were deleted.
- The page filters, sorts and pages the (capped) lists in the browser exactly as before; every change is saved through JSON routes and the answer replaces the page data (`apply()` in `_script.blade.php`). While a competitor is queued or running, the page polls `competitors.data` every 6 seconds and stops by itself.
- `keywords_found`, `shared_keywords` and `avg_position` are `null` until a keyword-data provider has reported them (shown as an em dash). Gap intents may be `unclear` (shown as "Unclear"), never guessed.
- Only "Create recommendation" is still not wired (Module 8).

## What exists
| File | Purpose |
|---|---|
| `resources/views/competitors/index.blade.php` | Page shell: header, preview panel (state, role, provider), five tabs, empty state, toast |
| `.../partials/_overview.blade.php` | Six KPI cards, two charts (ranking keywords per site, keyword gaps per competitor), side-by-side comparison table, top keyword gaps, content opportunities by type |
| `.../partials/_competitors.blade.php` | Competitor list (search, status, last crawled, pages, keywords), add, switch on/off, remove, plan-limit counter, suggested competitors |
| `.../partials/_keyword-gaps.blade.php` | Keyword gap table: search, intent / priority / competitor / cluster / status filters, sort, pagination, plan / dismiss / reopen |
| `.../partials/_content-gaps.blade.php` | Content gap table: search, intent / priority / competitor / type / action / status filters, sort, pagination, plan / dismiss / reopen |
| `.../partials/_clusters.blade.php` | Topic clusters with a suggested pillar page, counts, and links into the filtered gap tables |
| `.../partials/_dialogs.blade.php` | Competitor detail drawer, content-gap dialog, add competitor, remove confirmation, "not available yet" dialog |
| `.../partials/_script.blade.php` | Alpine logic (`competitorsModule`) |
| `.../mock.php` | **All sample data** (the `$cp` array): 4 competitors, 3 suggestions, 24 keyword gaps, 16 content gaps, 5 clusters |
| `resources/js/google-explorer.js` | Reused Chart.js wrapper from Module 5 (unchanged) |

## What works in the browser (frontend only)
Tabs; search, filters, sorting and pagination on both gap tables; plan / dismiss / reopen; competitor detail (topics, pages read, keywords it ranks for that you do not); content-gap detail (suggested title and slug, similarity to your closest page, subtopics); add competitor (domain normalised; rejects empty, invalid, IP/local names, your own domain, duplicates, and anything over the plan limit of 5); switch a competitor on or off (gaps and charts follow); remove with confirmation; accept or dismiss suggested competitors (provider switch); role-based show/hide (owner and SEO manager manage; editor and viewer are read-only); preview states (crawled, none added); light and dark theme. Edits live in the tab and vanish on reload.

## Row action menu and Reset filters (UI round 2)
- Every row of the Competitors, Keyword gaps and Content gaps tables has one three-dot button (sticky last column). It opens a single page-level menu (`_dialogs.blade.php`, `menu` state in `_script.blade.php`) placed with fixed coordinates from the button position, so table scroll areas cannot clip it; it flips upward near the bottom of the window and closes on outside click, Escape, scroll, resize or after an action.
- Menu items are the same actions the rows had before: Competitors: View details, Switch on/off, Remove competitor. Keyword gaps: Plan, Dismiss, Reopen, Create recommendation (not wired). Content gaps: View details, Plan, Dismiss, Reopen. Management items still show only for owner and SEO manager; read-only roles see a note.
- Keyword and content gap tables got a "Filters" panel with an active-filter count and a **Reset filters** button. The Competitors page has no filters, only a search box (so no Reset button). The button is disabled while nothing differs from the defaults. Reset also returns to page 1 and the default status ("Open and planned"); rows per page and sort order are not filters and are kept. The intent, priority, competitor, cluster and status filters are shared by the two gap tables, so resetting one resets both.

## Table layout (UI round 3)
- Table wrappers use `overflow-y-hidden` (with the existing horizontal scroll), so a sub-pixel of extra height can no longer produce a vertical scrollbar; tables grow with their rows and the last row is never cut off.
- Columns have explicit `min-w` values and wrapping headers; the Actions header is screen-reader text over a narrow column holding the three-dot button. The sticky Actions column was removed because it covered neighbouring columns when the table scrolled sideways.
- At 1280 px and wider all three tables fit their card with no scrollbar (checked 1440, 1366, 1280 and 1024). Below that the table scrolls sideways inside its card; no column overlaps or spills in any width tested (820 px included).

## What is NOT wired (marked "Not wired", opens a dialog saying nothing happened)
Refresh crawl and Refresh all (the polite, rate-limited competitor crawler), Export CSV, Connect a keyword-data provider, Create recommendation (Module 8). Competitor suggestions, volume and difficulty are shown only when the preview switch says a provider is connected (spec: no invented numbers). The overlap, shared-keyword, similarity and priority figures, and the suggested titles and slugs, are made-up examples; the real gap detection, TF-IDF similarity, topic extraction, intent classification and scoring are not implemented.

## Wiring (done 2026-12-18)
The text below is the original plan. It was carried out: `$cp` comes from `CompetitorExplorer`, the `$cp ??=` line, the preview panel and the `<x-google.not-wired>` tags for crawl, export and provider were removed (only Create recommendation keeps one).

Pass `$cp` with the same shape from the real controller and delete the `$cp ??= require ...` line, the preview panel and the `<x-google.not-wired>` tags. The competitor crawl safety rules (SSRF guard, robots.txt, limits, no storage of full bodies) belong to the backend and are not represented here beyond the messages shown.
