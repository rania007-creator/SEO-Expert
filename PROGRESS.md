# SEO EXPERT — Development Progress

> Updated by Claude Code after every completed task. Recalculate with `php tools/progress.php`.

<!-- PROGRESS:START -->

**Overall progress: 84%** (189 / 225 tasks) [################....]

| Module | Status | Progress | Tasks |
|---|---|---|---|
| Module 0 — Setup | DONE | 100% [####################] | 11/11 |
| Module 1 — User, Role and Project Management | DONE | 100% [####################] | 15/15 |
| Module 2 — Website Verification and Crawler | DONE | 100% [####################] | 18/18 |
| Module 3 — Technical SEO Audit | DONE | 100% [####################] | 13/13 |
| Module 4 — On-Page SEO and Content Analysis | DONE | 100% [####################] | 13/13 |
| Module 5 — Google Search Console and Analytics Integration | DONE | 100% [####################] | 14/14 |
| Module 6 — Keyword, Ranking and Opportunity Analysis | DONE | 100% [####################] | 13/13 |
| Module 7 — Competitor and Content Gap Analysis | In progress | 91% [##################..] | 11/12 |
| Module 8 — AI Recommendation and Content Assistant | DONE | 100% [####################] | 15/15 |
| Module 9 — SEO Action Center and Approval | DONE | 100% [####################] | 14/14 |
| Module 10 — WordPress and Custom Website Execution | In progress | 92% [##################..] | 12/13 |
| Module 11 — Verification, Monitoring and Alerts | In progress | 92% [##################..] | 12/13 |
| Module 12 — Dashboard and Report Generation | In progress | 76% [###############.....] | 10/13 |
| Module 13 — Audit Log and Security | Pending | 0% [....................] | 0/17 |
| Module A1 — Platform Administration (Admin Module) | In progress | 85% [#################...] | 18/21 |
| Module 14 — Final Integration and Release | Pending | 0% [....................] | 0/10 |

_Last recalculated: 2026-12-27 19:01 UTC_

<!-- PROGRESS:END -->

## Frontend Implementation Progress (separate from the overall percentage)
This section tracks **static UI previews built on mock data** for modules whose backend is not built. It is **not** part of the checklist, is **never added to** the overall percentage above, and no task is counted twice: the Module 6 checklist items stay unticked because they need backend work (Module 5 is no longer a preview: see its section below). Update it whenever UI work changes.

Legend: Done = built and covered by a test or check. Mock = runs on sample data only. Not done = not started or not verified.

| Aspect | Module 5 — Google Data | Module 6 — Keywords |
|---|---|---|
| Route and sidebar link | Done: `/projects/{project}/google`, sidebar "Google Data" (now the real controller) | Done: `/projects/{project}/keywords`, sidebar "Keywords" |
| Project-less entry page | Done: `/google` (access empty state, redirect or picker) | Done: `/keywords` (same) |
| Implemented UI | Search Console explorer, Analytics, Connection and property selection, sync history, disconnect dialog, page-detail panel | Overview, keyword table, keyword detail, opportunities (5 types), add keyword, CSV import |
| Data | **Real** (database, server-aggregated JSON endpoints). `mock.php` is no longer used | **Real** since 2026-12-17 (`KeywordsController`, server-side filters/sort/pages); `mock.php` deleted |
| Frontend interactions | Done and wired to the server: date range and compare, tabs, filter, sort, paginate, property selection, states and roles come from the backend | Done and wired to the server: tabs, date range, search, filters, sort, paginate, detail drawer, intent override, track, tags, delete, add, CSV import (preview and confirm), export. Only "Create recommendation" stays unwired (Module 8) |
| Responsive design | Built with the existing responsive patterns; **not verified** in a browser | Built with the existing responsive patterns; **not verified** in a browser |
| Light and dark theme | Uses design tokens; **not verified** in a browser | Uses design tokens; design-system test passes; **not verified** in a browser |
| Automated checks | 93 Module 5 tests (see the module report), authorization-matrix rows | 51 Module 6 tests (11 unit, 40 feature); full suite 1578 passed on 2026-12-17 plus the entry-page tests; authorization-matrix rows; script syntax and state logic exercised in Node (2026-12-17) |
| Integration | Sidebar, project switcher and project policies reused | Same, plus link to Google Data from its not-connected state |
| Browser QA | Done 2026-12-18 in headless Chrome (scripted, Chrome only): list, server-side search/filter/sort/paging, approve/reject, high-risk, conflict, comment/assign/edit, roles, desktop/tablet/mobile, light/dark, loading, error and empty states; no console errors |
| Remaining UI work | Browser QA at desktop, tablet and mobile | None ("Create recommendation" is wired to Module 8 since 2026-12-19) |
| **Not wired** | Nothing: Connect, Reconnect, Sync now, Disconnect, Save properties and CSV export are wired. Real Google calls are untested (no credentials) | Nothing (Create recommendation is wired to Module 8 since 2026-12-19). Export CSV and PDF and the provider connection are wired; the Semrush and Ahrefs clients are untested against the live APIs |

**Module 7 — Competitors & Gaps (frontend 2026-12-12; backend connected 2026-12-18, merged to main):**

| Aspect | Module 7 — Competitors & Gaps |
|---|---|
| Route and sidebar link | Done: `/projects/{project}/competitors`, sidebar "Competitors & Gaps" |
| Project-less entry page | Done: `/competitors` (access empty state, redirect or picker) |
| Implemented UI | Overview (KPIs, 2 charts, comparison table), Competitors (add, switch on/off, remove, detail, suggestions), Keyword gaps, Content gaps (with detail dialog), Topic clusters |
| Data | **Real** since 2026-12-18 (`CompetitorsController`, `CompetitorExplorer`); `mock.php` and the preview panel were deleted |
| Frontend interactions | Done and saved on the server: add (client and server validation, plan limit), switch on/off, remove, refresh (one or all, polls while a crawl runs), accept/dismiss suggestions, plan/dismiss/reopen gaps, CSV export of the filtered gaps. Tabs, search, filters, sort and paging still run in the browser on the server data. Roles and provider state come from the backend |
| Responsive design | Checked in headless Chrome at 1366, 1100, 820 and 390 px on the static preview (2026-12-12) and again with real data at 1366 and 390 px (2026-12-17): no page-level horizontal overflow on any tab |
| Light and dark theme | Checked in headless Chrome on the static preview (2026-12-12) and again with real data (2026-12-17, all tabs, both themes, screenshots reviewed for overview and mobile keyword gaps) |
| Automated checks | 47 Module 7 tests (5 unit, 42 feature: crawler, gap analysis, HTTP/roles/isolation, provider clients), authorization-matrix routes; full suite 1619 passed on 2026-12-18; page script exercised in Node against stubbed endpoints |
| Integration | Sidebar, project switcher and project policies reused |
| UI round 2 (2026-12-12) | Done: three-dot row action menu on the Competitors, Keyword gaps and Content gaps tables (same actions as before), Reset filters buttons, tidier filter panel and table columns, sticky Actions column. Frontend files only |
| UI round 3 (2026-12-12) | Done: Competitors page has search only (no filters, no Reset button); table wrappers no longer show an unwanted vertical scrollbar; explicit column widths, no column overlap or cell spill (measured at 1440, 1366, 1280, 1024 and 820 px); sticky Actions column removed. Frontend files only |
| Browser QA | **Scripted run on the connected page, 2026-12-17** (headless Chrome driven over the DevTools protocol, signed in as the demo owner, migrated dev DB, local fixture competitor sites; desktop 1366 and mobile 390, light and dark, all 5 tabs: no horizontal overflow, no console errors, no failed requests except expected 4xx). **No human click-through.** Earlier, on the static preview: headless Chrome screenshots (desktop, tablet, mobile, light and dark) and DOM measurements, no console errors seen, 24 script-logic checks in Node; no click-through in a real signed-in session. Below about 1024 px the tables still scroll sideways inside their card |
| **Not wired** | Nothing: Create recommendation is wired to Module 8 since 2026-12-19. The provider is connected on the Keywords page (the Competitors page links there) |

**Module 8 — AI Recommendation and Content Assistant (frontend 2026-12-13; backend connected 2026-12-18, working tree, not committed):**

| Aspect | Module 8 — AI Recommendations & Content Assistant |
|---|---|
| Route and sidebar link | Done: `/projects/{project}/recommendations`, sidebar "AI Assistant"; project-less entry `/recommendations` |
| Implemented UI | Overview, Recommendations (table, filters, drawer, row menu), Content assistant, Internal linking, Search intent, Usage & privacy: unchanged layout, now saved on the server |
| Data | **Real** since 2026-12-18 (`RecommendationsController`, `AiExplorer`); `mock.php` and the preview panel were deleted |
| Frontend interactions | Wired to the server: generate (queued job, progress polling), regenerate one, accept / done / dismiss / reopen, brief generation with server validation and save, link decisions, final intent choice, CSV export with the table filters, roles and AI state from the backend |
| AI | Provider-independent `LlmClient` (OpenAI-compatible and Anthropic adapters, fake in tests). **No live AI call has been made (no key).** Without a key: rule-based advice and template briefs, labelled on the page |
| Automated checks | 114 Module 8 tests; full suite 1808 passed on 2026-12-19 (see `docs/module-reports/module-08.md`); page script exercised in Node against stubbed endpoints; authorization-matrix routes |
| Browser QA | **Scripted run 2026-12-19** (headless Chrome 159 over DevTools, scratch DB `seo_expert_qa`, owner and viewer; 1366 / 820 / 390 px, light and dark; 103/103 checks; no console errors, no failed requests, no horizontal overflow). **No human click-through.** |
| **Not wired** | Add link to page (Module 10). Wired since 2026-12-19: automatic run after a crawl, article ideas / expansion / refresh (rule-based), advice editing, evidence links, Create recommendation on Keywords and Competitors, link to the Action Center action |

**Module 9 — SEO Action Center and Approval (frontend 2026-12-13; backend connected 2026-12-18, working tree, not committed):**

| Aspect | Module 9 — SEO Action Center |
|---|---|
| Route and sidebar link | Done: `/projects/{project}/actions`, sidebar "Action Center"; project-less entry `/actions` |
| Implemented UI | Unchanged layout: Overview, Actions table, Board, Activity, Approval rules, detail drawer, decision dialogs. Now saved on the server |
| Data | **Real** since 2026-12-18 (`ActionCenterController`, `ActionExplorer`, `ActionQuery`); search, filters, sort and paging run on the server (constant query count); `mock.php` and the preview panel were deleted |
| Backend | `actions`, `action_status_history`, `action_comments`, `action_runs`; `ActionWorkflow` (only writer of status), `ApprovalService`, `ActionFactory`, high-risk one-time token, `ExecutionContract` + `PendingIntegrationExecutor`, `ExecuteActionJob` (queue `execution`), `actions:dispatch-due`, `ActionVerifier`, `ActionStaleness`, audit events, in-app notifications |
| Module 8 link | `RecommendationCreated` / `InternalLinkAccepted` events create actions; "Send to Action Center" in the AI Assistant is wired |
| Automated checks | 82 Module 9 tests in 8 files (unit, workflow, HTTP, execution, creation, lifecycle/end-to-end, pagination, architecture); full suite 1768 passed on 2026-12-18; Pint and PHPStan clean; `npm run build` ok; authorization-matrix routes (see `docs/module-reports/module-09.md`) |
| Browser QA | **Not done** for the connected page (no browser run, no responsive or dark-mode check after the change) |
| **Not real** | **Nothing is written to a website:** no WordPress or custom-API adapter exists (Module 10), so approved actions wait ("Connect a website integration"). The execute and verify path was tested only with a fake executor and fake fetcher. Rollback is in the contract but unused. Not built: owner notification of new pending approvals, a `cancelled` status (rejecting does that) |

See `docs/module-reports/module-09.md` and `docs/MODULE9_FRONTEND.md`.

**Module 12 — Dashboard and Report Generation (frontend only, 2026-12-13, branch `main` working tree, not committed):**

| Aspect | Module 12 — SEO Dashboard and Reports |
|---|---|
| Routes and sidebar links | Done: `/projects/{project}/seo-dashboard` ("SEO Dashboard") and `/projects/{project}/reports` ("Reports"), SEO tools group. The existing `/dashboard` (project list) is unchanged |
| Project-less entry pages | Done: `/seo-dashboard` and `/reports` (access empty state, redirect or picker) |
| Implemented UI | Dashboard: date range and compare, summary tiles, health score with five groups, organic performance KPIs and trend chart with table view, priority issues, keyword overview, recent activity; loading, error and new-project states. Reports: builder, history table, schedules, branding with cover preview, layout preview, share and delete dialogs |
| Data | Mock (`seo-dashboard/mock.php`, `reports/mock.php`, labelled on both pages). **Nothing is aggregated, generated, stored, shared, scheduled or emailed** |
| Frontend interactions | Done (browser only): filters, validation, simulated generation (queued, generating, ready, failed), share link, schedules, branding, four preview roles. Edits are lost on reload |
| Responsive design | Checked in headless Chrome at 1440, 820 and 390 px: no horizontal page overflow |
| Light and dark theme | Checked in headless Chrome on both pages |
| Automated checks | Feature tests (render, sidebar, guests and non-members, entry pages, read-only, sample-data shape), two authorization-matrix rows |
| Integration | Sidebar, project switcher, policies and the Module 5 chart wrapper reused; no existing module changed |
| Browser QA | Partial: scripted headless Chrome run signed in as the demo owner (states, roles, validation, generation, share, schedule, branding; no console errors); no manual click-through |
| **Not wired (needs backend)** | `DashboardService` and summaries, chart endpoints, `ReportBuilder`, PDF generation and download, share tokens, scheduler and email, logo upload, CSV exports |

**Module 12 UI correction (frontend only, 2026-12-13, not committed):** the two Module 12 tables that have row actions (Reports history, Schedules) now show a visible **Actions** heading and one three-dot menu per row; the same actions (Download, Share, Regenerate, Delete; Pause/Resume, Remove) moved into a dropdown with the same role and status rules. The dropdown is fixed-position (not clipped by the table scroll area), flips upward near the bottom, and closes on outside click, Escape and scroll. The dashboard tables have no row actions and were left unchanged. Files: `reports/partials/_history`, `_schedule`, `_dialogs`, `_script`. Checked in headless Chrome (every action, viewer role, 1440, 820 and 390 px, light and dark, no console errors).

Backend written for Module 12 itself: none. Module 12 checklist items (M12.1–M12.9) stay unticked; the summary table is unchanged. See `docs/MODULE12_FRONTEND.md`.

**Sidebar consistency update (frontend only, 2026-12-13, not committed):** the shared sidebar (`layouts/sidebar.blade.php`, used by Project Owner, SEO Manager, Editor, Viewer and by the Super Admin on non-admin pages) now matches the Super Admin sidebar: same background, logo with "Workspace" subtitle, collapse/expand button (same behaviour and same saved choice), grouped section headings (Dashboard, Workspace, SEO tools, Administration for Super Admin only), item size and spacing, blue active item, hover, scrollbar, and a bottom profile card (avatar, name, role, link to the existing profile page). Items, routes, role visibility and active rules are unchanged; the decorative chart was removed to match. `layouts/app.blade.php` only switched its `x-data` to the new `appShell()`. The Super Admin layout was not touched. Checked in headless Chrome as Owner, SEO Manager, Editor, Viewer and Super Admin at 1440, 820 and 390 px (light and dark, collapse, short-height scroll, active item on several pages): no console errors besides the expected 403 on unverified projects. Full suite 1375 passed.

What is real versus mock: only the routes, the controllers that render the pages (`GooglePreviewController`, `CompetitorsPreviewController`, `ProjectEntryController`, `ActionCenterPreviewController`) and project authorization are real. Every number, keyword, ranking, opportunity and chart is sample data. Modules 7 to 13: no UI or backend started.

Last verified: full suite 1417 passed (2026-12-13).

**Main Dashboard redesign (user-level workspace overview, frontend only, 2026-12-13, branch `main` working tree, not committed):** the sidebar "Dashboard" page (`/dashboard`) no longer shows the project list. It is a workspace overview across every project the user can access, with no project selection needed. Not the per-project SEO Dashboard (unchanged).

| Aspect | Main Dashboard |
|---|---|
| Sections | Summary cards (projects, keywords, average position, competitors, audits, pending recommendations, pending approvals, completed actions, reports, alerts), organic performance chart (clicks / impressions, table view), SEO health by project, keyword rankings (improved / declined, average position), compact projects table, needs-attention list, alerts, recent activity, quick actions, recent reports |
| Real data | Project list: name, domain, verification, your role, links (same `Project::visibleTo` rule as the project list; other users' projects never appear). The "Website not verified yet" task (owners only) |
| Sample data | Every SEO figure, trend, alert, activity and report (`resources/views/dashboard/mock.php`), derived only from the user's accessible projects, labelled Sample on the page. Nothing calculated, saved or sent |
| States | Empty workspace, loading, error (preview switch), no verified project (performance unavailable), per-list empty states |
| Routing change | `DashboardController` now returns the new view (it used to call `ProjectController::index`). Same Super Admin redirect and same "All projects" session reset. No other backend file touched |
| Checks | `MainDashboardTest` (7 tests), full suite 1424 passed. Headless Chrome as owner and viewer: desktop, tablet, mobile, light and dark, no horizontal overflow, no script errors, every link opened, preview switches work |
| UI round 2 (2026-12-13) | Bottom row rebalanced: Recent activity 5/12, Quick actions and Recent reports stacked in a wider 7/12 column (stacked full width below 1280 px); quick actions are an even two-column grid with icon tiles, no clipped labels. Row actions of the projects table, Needs attention, Alerts and Recent reports now use the existing three-dot menu (fixed-position, never clipped; same actions as before: Open project / SEO Dashboard / Open / Verify / Review); projects table heading is now "Actions". Activity lines keep their inline "Open" link. Frontend view only. Checked in headless Chrome at 1440, 1100, 820 and 390 px, light and dark: no overflow, no console errors, all 10 menus open on top, stay on screen and close with Esc |
| Limitations | Quick-action entry links open an unverified project and get its existing 403 (the viewer demo account has only an unverified project). No manual click-through in a signed-in desktop session. Figures stay sample until the reporting backend exists |

## Current focus
- Module 12 — backend and UI wiring done 2026-12-26 on branch `module/12-dashboard-reports` (committed locally, not pushed). M12.8 partial; M12.T done (automated tests); full recompute 3.1–3.9 s is above the 3 s target; M12.Q manual QA not done. See `docs/module-reports/module-12.md`.
- Module 9 — frontend (2026-12-13) **and backend (2026-12-18)** done in the working tree (not committed); no real website execution (Module 10 adapters); browser QA done 2026-12-18. See `docs/module-reports/module-09.md`.
- Module 8 — frontend (2026-12-13), backend (2026-12-18) and the remaining non-LLM functionality (2026-12-19: automatic run after a crawl, content modes, advice editing, evidence links, Create recommendation buttons, Action Center link) done. **Live AI is intentionally deferred and has never been run (no key).** M8.Q: browser QA with real input events done 2026-12-18 (see the report); M8.G done (tag module-08-complete). See `docs/module-reports/module-08.md`.
- Module 7 — frontend (2026-12-12) **and backend (2026-12-18)** done, committed and merged to main; the page now reads real data. Scripted browser QA done 2026-12-17 (see the module report); a human click-through (M7.Q) is open. Committed, merged to main and pushed 2026-12-17 (M7.G); the tag waits for M7.Q. See `docs/MODULE7_FRONTEND.md` and `docs/module-reports/module-07.md`.
- Module 6 — frontend (2026-12-12) **and backend (2026-12-17)** done; the page now reads real data. Manual QA done by the owner; committed on `feature/module-06-keywords`, merged to `main` and pushed (2026-12-17, no tag). See `docs/MODULE6_FRONTEND.md` and `docs/module-reports/module-06.md`.
- Google Data / Keywords entry pages (`ProjectEntryController`) added 2026-12-12, same branch.
- Module 5 — frontend done and backend built (2026-12-16); committed, merged to `main` (merge `6f42986`) and tag `module-05-complete` pushed (2026-12-17); M5.Q reported done by the project owner. Nothing open (corrected 2026-12-18 from Git history).
- Module 4 — done 2026-12-16: implemented, manual QA done 2026-12-15, `composer check` green (1435 tests), tag `module-04-complete`. Automated tests verified 2026-12-15: Module 4 suites 211/211 pass; full suite 1435/1435 pass (see the Module 4 section). Re-verified 2026-12-18 on `main`: Module 4 suites 211 passed, 0 failed (1048 assertions); full suite 1617 passed, 2 failed (7566 assertions), the 2 failures being in Module 7 (see the Module 7 section). Commit `b43ddaf` is in `main` and `origin/main`; tag `module-04-complete` exists locally and on GitHub.
- Module A1 — implemented and merged to main (PR #1); A1.5 (Super Admin profile tests), A1.Q (browser QA) and A1.G (tag) still open.
- Requested, not started: email service for the places that need it (needs the owner's decision on backend changes, mail driver and which events).

## Module 0 — Setup
- [x] M0.1 Prerequisites verified and recorded in docs/ENVIRONMENT.md
- [x] M0.2 Laravel 12 project created, packages installed
- [x] M0.3 .env / .env.example / .env.testing configured; databases created
- [x] M0.4 Quality tooling: phpunit.xml (Unit/Feature/Security), Larastan, Pint, composer scripts
- [x] M0.5 Shared code: Clock, Queues, enums, config/seo.php, contracts
- [x] M0.6 AuditLogger + append-only audit_logs migration and model
- [x] M0.7 Test helper trait CreatesProjects (skeleton) and layout shell with sidebar and error pages
- [x] M0.8 PROGRESS.md and tools/progress.php working
- [x] M0.9 docs/ and README written
- [x] M0.10 Phase 0 tests passing; composer check green
- [x] M0.11 Git: GitHub remote configured, first push, tag module-00-complete

## Module 1 — User, Role and Project Management
- [x] M1.1 Migrations
- [x] M1.2 Enums, models, factories
- [x] M1.3 Authentication hardening (on top of Breeze)
- [x] M1.4 Access layer
- [x] M1.5 Project management
- [x] M1.6 Team management (owner only)
- [x] M1.7 Super Admin foundation
- [x] M1.8 Audit events (use Phase 0 `AuditLogger`)
- [x] M1.9 Views
- [x] M1.10 Plan-limit hook
- [x] M1.11 Seeders/factories
- [x] M1.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M1.Q Manual QA checklist executed and defects fixed
- [x] M1.D Docs updated (docs/module-reports/module-01.md, README)
- [x] M1.G composer check green; committed; merged to main; tag pushed

## Module 2 — Website Verification and Crawler
- [x] M2.1 Migrations/models/factories
- [x] M2.2 SSRF guard `SsrfGuard`
- [x] M2.3 `HttpFetcher` (contract + real + fake)
- [x] M2.4 `UrlNormalizer`
- [x] M2.5 `RobotsTxt` parser
- [x] M2.6 `SitemapReader`
- [x] M2.7 `PageParser` (DomCrawler)
- [x] M2.8 `CrawlerService`
- [x] M2.9 `LinkGraph` post-processing
- [x] M2.10 Jobs
- [x] M2.11 Verification
- [x] M2.12 UI
- [x] M2.13 Scheduling & maintenance
- [x] M2.14 Fixture site and router
- [x] M2.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M2.Q Manual QA checklist executed and defects fixed
- [x] M2.D Docs updated (docs/module-reports/module-02.md, README)
- [x] M2.G composer check green; committed; merged to main; tag pushed

## Module 3 — Technical SEO Audit
> **Update 2026-12-12 (user request):** PDF export added next to CSV on Audit Overview, Issues and On-Page (JSON link removed from those three pages; the Rule-detail page still offers CSV + JSON). New: `AuditPdfExportController`, `OnPagePdfExportController`, routes `audit.export.pdf` / `onpage.export.pdf`, templates `audit/pdf.blade.php` and `audit/onpage/pdf.blade.php`. PDFs follow the on-screen filters and list at most 500 rows (the CSV has all). CSV/JSON code unchanged. Checked by hand over HTTP (valid PDFs, CSV unchanged); no automated tests were written for it yet and the PDF layout was not viewed on screen.
- [x] M3.1 Migrations/models
- [x] M3.2 Rules engine core
- [x] M3.3 Technical rules (each = one class + unit tests)
- [x] M3.4 `ScoreCalculator`
- [x] M3.5 `AnalyzeCrawlJob`
- [x] M3.6 Performance basics
- [x] M3.7 Audit UI
- [x] M3.8 Audit events and notifications
- [x] M3.9 Config
- [x] M3.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M3.Q Manual QA checklist executed and defects fixed
- [x] M3.D Docs updated (docs/module-reports/module-03.md, README)
- [x] M3.G composer check green; committed; merged to main; tag pushed

## Module 4 — On-Page SEO and Content Analysis
> **Audit and test verification (2026-12-15, no code changed):** Module 4 backend and UI were checked by reading the code; all 22 on-page and content rules, `PageAnalyzer`, `OnPageRunner`, `IntentClassifier`, the On-Page UI, keyword forms, CSV/PDF export and events are implemented and wired into `AuditRunner`. Open items are only M4.Q (manual QA) and M4.G (composer check, tag). Automated tests run against `seo_expert_test` (dev database untouched):
> - **Re-verified 2026-12-18 (no code changed):** Module 4 suites 211 passed, 0 failed (1048 assertions); full suite on `main` 1617 passed, 2 failed (7566 assertions). Both failures are Module 7 tests (`tests/Feature/Competitors/CompetitorsHttpTest.php`), not Module 4. The figures below are the 2026-12-15 results and are kept as history.
> - Module 4 suites (`tests/Feature/OnPage`, `tests/Unit/OnPage`, `tests/Unit/Content`, `AuditGroundTruthTest`): **211 passed, 0 failed, 0 skipped** (1048 assertions).
> - Full suite: first run 1390 passed, 45 failed, all from a stale `public/build` Vite manifest missing `resources/js/google-explorer.js`. After `npm run build` (no source change): **1434 passed, 1 failed, 0 skipped** (1435 tests, 6497 assertions).
> - The one remaining failure, `Projects\ProjectManagementTest::test_create_project_button_stays_visible_on_dashboard_and_projects_at_the_plan_limit`, never seeded the free plan, so `PlanLimits` treated the account as unlimited. Fixed in the test only (`$this->seed(PlanSeeder::class)`, assertions unchanged). Full suite after the fix: **1435 passed, 0 failed, 0 skipped** (6499 assertions).
> - Documentation synchronised 2026-12-15: README Module 4 row added, `docs/TRACEABILITY.md` FR-13/14/15/17/18 ticked with test references (FR-45 stays partial), `docs/module-reports/module-04.md` re-verification section added. Still open: the PDF export has access tests only, UC-03 is unticked until Module 4 manual QA, and M4.Q and M4.G are not done.
> **M4.Q manual QA run (2026-12-15, results recorded here; M4.Q ticked 2026-12-16 on the owner's approval).** Real browser (headless Chrome driven by a script) against the running app on `seo_expert_test` (dev database untouched), the fixture site `php -S 127.0.0.1:8081` and a queue worker. QA project "QA Fixture Site" (id 5975, set to verified directly in the test database). Fresh crawl #518: 28 pages, 4 errors, audit ran by itself (health 66, 97 open issues). No application code was changed; no Module 4 bug was found.
> - **Passed:** On-Page tab renders (cards, histogram, score bands match the database: on-page 88, content 92, average 84, median words 3,980); all 16 problem filters, 3 score bands, keyword filter, search (including `%` and `_`) and bad query parameters match independent SQL counts; sort by score, words, issues, address; page checklists of 7 fixture pages match the HTML source (title, description, H1, heading skip, images, viewport, external links, duplicates, thin page); page detail on the crawl page shows the SEO score card and link; target keyword: save, rescore, idempotent re-save, clear, 121-character and `<`/`>` rejection with the value kept, special characters escaped, audit event `page.target_keyword_set` stored; project keywords saved and logged (`audit.keywords_updated`); audit re-run from the button: 8 keyword issues appeared (97 to 105 open), page scores identical before and after, summary and overview refreshed (average 84 to 82, bands 5/17 to 7/15, on-page 88 to 87); overview shows five parts with Authority "n/a"; CSV (all rows, filtered, UTF-8 BOM) and PDF (valid `%PDF`) exports; roles: manager sets page and project keywords, editor sets page keywords only (403 on project keywords), viewer sees no form and gets 403 on both; no horizontal page overflow at 390, 820 and 1440 px (tables scroll inside their cards); dark theme checked on list and detail; no console errors; no server errors logged during the run.
> - **Not exercised (blocked or covered by automated tests only):** pagination (22 pages fit on one page of 25); TC-10 "fix a duplicate title and crawl again" (needs editing the fixture files, covered by `AuditGroundTruthTest`); empty state of a project without a crawl and an unaudited crawl (feature tests); XSS fixture page (feature test `test_crawled_text_is_escaped_and_long_values_are_truncated`); PDF layout was not viewed visually; no keyboard-only walkthrough beyond label, focus and `maxlength` of the keyword field; real-device mobile not tested.
> - **Observations (not defects):** after saving a page keyword, the overview and On-Page summary (average, bands, histogram) stay as they were until the audit is run again; the success message only mentions "keyword issues". The browser's single-line field strips line breaks before submit, so the server-side line-break rule is only reachable outside the browser.
> - **Test data left in `seo_expert_test`** (seeded demo users, project 5975, crawl 518); the next `RefreshDatabase` test run wipes it.
- [x] M4.1 Migrations
- [x] M4.2 On-page rules (register in config)
- [x] M4.3 Content rules
- [x] M4.4 Search intent classifier (rule-based first)
- [x] M4.5 Page-level analysis service `PageAnalyzer`
- [x] M4.6 Score integration
- [x] M4.7 Rule-based recommendation text
- [x] M4.8 UI
- [x] M4.9 Exports and events
- [x] M4.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M4.Q Manual QA checklist executed and defects fixed
- [x] M4.D Docs updated (docs/module-reports/module-04.md, README)
- [x] M4.G composer check green; committed; merged to main; tag pushed

## Module 5 — Google Search Console and Analytics Integration
> **Status (corrected 2026-12-18 from Git history: merged to `main` in `6f42986`, tag `module-05-complete` pushed; M5.Q and M5.G are ticked below).** Earlier status text (2026-12-16, "uncommitted on `main`"): the backend is built and connected to the existing frontend: OAuth (owner only, read-only scopes), encrypted tokens with refresh and revocation handling, property choice with warnings, incremental sync job + daily scheduler + "Sync now", server-aggregated explorer endpoints, CSV export, page-detail search panel and the "impressions + crawl problems" list. Automated tests pass; **not yet done:** manual QA with a real Google account and in a browser (M5.Q), commit/merge/tag (M5.G). See `docs/module-reports/module-05.md`, `docs/MODULE5_FRONTEND.md` and `docs/INTEGRATIONS.md`.

- [x] M5.1 Migrations/models
- [x] M5.2 OAuth flow (owner only, verified project required)
- [x] M5.3 Token lifecycle (FR-21)
- [x] M5.4 Property selection
- [x] M5.5 Clients (contracts + real + fakes)
- [x] M5.6 Normalizers
- [x] M5.7 Incremental sync (`SyncGoogleDataJob`, queue `sync`)
- [x] M5.8 Performance explorer UI
- [x] M5.9 Join with crawl data
- [x] M5.10 Config and docs
- [x] M5.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M5.Q Manual QA checklist executed and defects fixed (performed by the project owner, reported 2026-12-17; the property had no Search Console data yet at the time of the earlier checks)
- [x] M5.D Docs updated (docs/module-reports/module-05.md, README)
- [x] M5.G Full suite (1578 passed), Pint and PHPStan green; committed; merged to main; tag `module-05-complete` pushed (2026-12-17)

## Module 6 — Keyword, Ranking and Opportunity Analysis
> **Status (2026-12-17): backend built and connected to the existing frontend; manual QA done by the owner; committed on `feature/module-06-keywords`, merged to `main` and pushed.** `/projects/{project}/keywords` is served by `KeywordsController` (the old `KeywordsPreviewController` and `mock.php` were removed). Keywords, ranking history and opportunities are derived from the imported Search Console data (`search_metrics`); volume and difficulty exist only when the owner connects a Semrush or Ahrefs key (otherwise "not available", nothing is estimated). Details, tests and limits: `docs/module-reports/module-06.md`, `docs/MODULE6_FRONTEND.md`.
>
> | Piece | State |
> |---|---|
> | Overview (KPI cards, trend and distribution charts, movers, top opportunities) | Real data, server-aggregated |
> | Keyword table (search, 5 filters, sort on 10 columns, pagination, sparkline) | Real data, filtered/sorted/paged on the server |
> | Keyword detail (history chart, ranking URLs, related keywords, intent override, tags, tracking, delete) | Real, saved through the controller |
> | Opportunities (5 types, priority, evidence, estimated gain, filters, pagination) | Real, detected and scored by the detectors |
> | Add keyword, CSV import (preview + confirm), export CSV and PDF (header Export menu, current filters; PDF capped at 1,000 rows) | Real |
> | Layout (2026-12-17) | Overview: six cards in two rows of three, two equal-width charts. Keywords tab: Add keyword / Import CSV / Recalculate above the filters on the right, Export menu in the page header, tidier filter grid, Reset Filters at the bottom right of the filter card |
> | Connect / refresh / disconnect a keyword-data provider | Real (verified with `Http::fake()` only, not against the live Semrush/Ahrefs APIs) |
> | "Create recommendation" | Wired to Module 8 on 2026-12-19 |
- [x] M6.1 Migrations/models
- [x] M6.2 Keyword ingestion
- [x] M6.3 Ranking history
- [x] M6.4 Detectors (pure services, unit-testable)
- [x] M6.5 `OpportunityScorer`
- [x] M6.6 Search intent labelling
- [x] M6.7 Optional keyword data providers
- [x] M6.8 UI
- [x] M6.9 Links to other modules
- [x] M6.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M6.Q Manual QA checklist executed and defects fixed
- [x] M6.D Docs updated (docs/module-reports/module-06.md, README)
- [x] M6.G composer check green; committed; merged to main; pushed (no tag was requested)

## Module 7 — Competitor and Content Gap Analysis
> **Test status (re-verified 2026-12-18):** two Competitors HTTP tests (`test_adding_is_validated`, `test_suggestions_come_from_the_provider_and_can_be_accepted_or_dismissed`) failed on this machine because the local `.env` / `.env.testing` set `CRAWLER_ALLOW_PRIVATE_HOSTS=true`, so IP addresses were accepted as competitor domains. Confirmed by running with the value forced to `false` (47 passed). Fixed in the tests only: `BuildsCompetitorData::setUpBuildsCompetitorData()` now sets `seo.crawler.allow_private_hosts` to `false` for every Module 7 test; application behaviour and `.env` unchanged. Result now: Module 7 suites 47 passed, 0 failed (309 assertions); full suite 1619 passed, 0 failed (7589 assertions).
>
> **Status (2026-12-18): backend built and connected to the existing frontend; committed on `feature/module-07-competitors` and merged to `main` (merge `5fadb6e`, M7.G); not yet clicked through by a person (M7.Q open, scripted headless-Chrome run only); no `module-07-complete` tag until M7.Q is done.** `/projects/{project}/competitors` is served by `CompetitorsController` (the old `CompetitorsPreviewController` and `mock.php` were removed). Competitors are crawled politely in the background; gaps come from stored crawl data and from the optional keyword-data provider (Semrush or Ahrefs, connected on the Keywords page). Without a provider there are no keyword gaps, no suggestions, no volumes (nothing is estimated); content gaps still work from the crawled pages. Details, tests and limits: `docs/module-reports/module-07.md`, `docs/MODULE7_FRONTEND.md`.
>
> | Piece | State |
> |---|---|
> | Competitor list (add, switch on/off, remove, detail drawer, search) | Real, saved through the controller; plan limit, own-domain, duplicate and public-domain checks on the server |
> | Competitor crawl (max 50 pages, depth 2, at least 1 s delay, robots.txt, SSRF guard, no bodies stored) | Real, queued (`crawl` queue), weekly `competitors:refresh`, manual refresh rate-limited |
> | Keyword gaps (filters, sort, pagination, plan/dismiss/reopen, CSV) | Real when a provider is connected; verified with the fake provider and `Http::fake()` only, not against the live Semrush/Ahrefs APIs |
> | Content gaps (TF-IDF topic match, 5 actions, content type, suggested title and slug, subtopics, priority, CSV) | Real, from crawled competitor pages and your latest crawl |
> | Topic clusters and overview cards, charts, comparison table | Real |
> | Suggested competitors (accept/dismiss) | Real when a provider is connected |
> | "Create recommendation" | Wired to Module 8 on 2026-12-19 |

- [x] M7.1 Migrations/models
- [x] M7.2 Competitor management
- [x] M7.3 Polite competitor crawler (reuse Module 2 components)
- [x] M7.4 Topic extraction (`TopicExtractor`)
- [x] M7.5 Gap analyzers
- [x] M7.6 Content opportunity engine (rule-based part)
- [x] M7.7 UI
- [x] M7.8 Scheduling
- [x] M7.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [ ] M7.Q Manual QA checklist executed and defects fixed (2026-12-17: scripted run in headless Chrome, signed in, on the migrated dev DB with three local fixture sites: 1 defect found and fixed, 0 console errors; **no human click-through**, so left open, same convention as Modules 3-6. Details in `docs/module-reports/module-07.md`)
- [x] M7.D Docs updated (docs/module-reports/module-07.md, README)
- [x] M7.G composer check green; committed; merged to main; pushed (2026-12-17; branch `feature/module-07-competitors`; no `module-07-complete` tag yet because M7.Q is still open)

## Module 8 — AI Recommendation and Content Assistant
- [x] M8.1 Migrations/models
- [x] M8.2 `LlmClient` contract + adapters
- [x] M8.3 `PromptBuilder`
- [x] M8.4 `ResponseValidator`
- [x] M8.5 `RecommendationService` pipeline
- [x] M8.6 `GenerateRecommendationsJob` (job, chunks, budget, throttle, manual run, and the automatic run after a completed crawl + audit with a once-per-crawl guard; no per-project switch, not a documented requirement)
- [x] M8.7 Content Assistant (`ContentAssistant` service) (content brief; article ideas, content expansion and content refresh as rule-based `ContentModes`, labelled Template (no AI))
- [x] M8.8 Internal Linking Engine
- [x] M8.9 Search-intent labelling with AI
- [x] M8.10 UI (all screens connected; editors can edit the advice text with the original kept and audited; evidence links to real records; Create recommendation wired on Keywords and Competitors; link to the Action Center action)
- [x] M8.11 Architecture guard
- [x] M8.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M8.Q Manual QA checklist executed and defects fixed (2026-12-18: real Chrome 159 driven with genuine mouse and keyboard events over the DevTools protocol, dev DB project 4 85/85 and scratch DB 30/30; no defect found; the Content assistant and Create recommendation flows were exercised with mouse clicks; it was driven by a script, not typed by a person)
- [x] M8.D Docs updated (docs/module-reports/module-08.md, README)
- [x] M8.G composer check green; committed; merged to main; tag pushed (commit a15e421, merge beb81aa, tag module-08-complete)

## Module 9 — SEO Action Center and Approval
- [x] M9.1 Migrations/models
- [x] M9.2 `ActionWorkflow` (state machine, single source of truth)
- [x] M9.3 Action creation
- [x] M9.4 Decisions
- [x] M9.5 High-risk confirmation (FR-34)
- [x] M9.6 Execution contract (no real execution yet: the contract, job, dispatcher and verifier are built and tested with a fake executor; real adapters are Module 10)
- [x] M9.7 Stale-approval support
- [x] M9.8 Notifications and audit
- [x] M9.9 UI
- [x] M9.10 Settings
- [x] M9.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M9.Q Manual QA checklist executed and defects fixed (scripted headless-Chrome QA, see module-09.md)
- [x] M9.D Docs updated (docs/module-reports/module-09.md, README)
- [x] M9.G composer check green; committed; merged to main; tag pushed (`module-09-complete`, 2026-12-18)

## Module 10 — WordPress and Custom Website Execution
- [x] M10.1 `WebsiteAdapter` contract
- [x] M10.2 `WordPressAdapter`
- [x] M10.3 Helper plugin (optional, documented)
- [x] M10.4 `CustomApiAdapter`
- [x] M10.5 `ExecutionService` (replaces `PendingIntegrationExecutor`)
- [x] M10.6 Rollback
- [x] M10.7 Jobs and scheduling
- [x] M10.8 UI
- [x] M10.9 Security of the integration
- [x] M10.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M10.Q Manual QA checklist executed and defects fixed
- [x] M10.D Docs updated (docs/module-reports/module-10.md, README)
- [ ] M10.G composer check green; committed; merged to main; tag pushed

## Module 11 — Verification, Monitoring and Alerts
- [x] M11.1 Migrations/models
- [x] M11.2 `VerificationService` (replaces `AdapterVerifier` as the default)
- [x] M11.3 Regression guard
- [x] M11.4 `SnapshotService` + `TakeSnapshotJob` (daily, per project, staggered)
- [x] M11.5 Key-page health checks
- [x] M11.6 Alert rules (`AlertRules/*`, each a class with config thresholds)
- [x] M11.7 `AlertService`
- [x] M11.8 Scheduler
- [x] M11.9 UI
- [x] M11.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [x] M11.Q Manual QA checklist executed and defects fixed
- [x] M11.D Docs updated (docs/module-reports/module-11.md, README)
- [ ] M11.G composer check green; committed; merged to main; tag pushed

## Module 12 — Dashboard and Report Generation
- [x] M12.1 Migrations/models
- [x] M12.2 `DashboardService` + precomputed summaries
- [x] M12.3 Chart endpoints
- [x] M12.4 `ReportBuilder` + section builders
- [x] M12.5 PDF generation
- [x] M12.6 Sharing and scheduling
- [x] M12.7 Basic report branding (white-label foundation)
- [ ] M12.8 Export consistency (FR-45) — partial: new `ExportService` for 3 new exports + 30/min limit on 4 existing exports; the 8 existing exports were not migrated (owner decision 1(a))
- [x] M12.9 UI
- [x] M12.T Tests written and all passing (unit, feature, authorization, security, edge cases) — automated tests only: full suite 1997 passed, 0 failed, 1 skipped (opt-in performance benchmark, not a pass: recompute 3.1–3.9 s > 3 s target), 10277 assertions, 384 s
- [ ] M12.Q Manual QA checklist executed and defects fixed
- [x] M12.D Docs updated (docs/module-reports/module-12.md, README)
- [ ] M12.G composer check green; committed; merged to main; tag pushed

## Module 13 — Audit Log and Security
- [ ] M13.1 Audit log integrity
- [ ] M13.2 Event catalogue and coverage
- [ ] M13.3 Audit log UI (owner only; FR-43)
- [ ] M13.4 Security headers & transport
- [ ] M13.5 Rate limiting audit
- [ ] M13.6 Authorization audit
- [ ] M13.7 Input/output safety review
- [ ] M13.8 Secrets and data protection
- [ ] M13.9 Read-only API layer (SRS "API Layer")
- [ ] M13.10 Super Admin area (platform level)
- [ ] M13.11 Dependency and static checks
- [ ] M13.12 Privacy and data lifecycle
- [ ] M13.13 Security documentation
- [ ] M13.T Tests written and all passing (unit, feature, authorization, security, edge cases)
- [ ] M13.Q Manual QA checklist executed and defects fixed
- [ ] M13.D Docs updated (docs/module-reports/module-13.md, README)
- [ ] M13.G composer check green; committed; merged to main; tag pushed

## Module A1 — Platform Administration (Admin Module)
- [x] A1.1 Decision gate (D1–D4 answered by the user, recorded in docs/DECISIONS.md)
- [x] A1.2 Migrations, enums, models, factories
- [x] A1.3 Super Admin sign-in redirect and first-start setup link (`admin:create`)
- [x] A1.4 Admin shell, authorization and platform home
- [ ] A1.5 Super Admin profile: existing profile page is reused, but the required tests for a Super Admin account (current-password, duplicate email, weak password, cancel) are not written yet
- [x] A1.6 User administration (Manage users and roles; FR-47)
- [x] A1.7 System settings (FR-48; non-secret settings only, decision D3)
- [x] A1.8 Subscription plans and account plans (FR-49)
- [x] A1.9 Plan-limit enforcement (projects, pages per crawl, team members)
- [x] A1.10 All-projects view (read-only, FR-50)
- [x] A1.11 Platform audit log view (FR-51; integrity badge waits for Module 13)
- [x] A1.12 Platform problems (FR-51; integration events wait for Modules 5/11)
- [x] A1.13 Platform alerts (FR-52; `audit:verify-chain` alert waits for Module 13)
- [x] A1.14 Audit events (plain event names; AuditEvents class waits for Module 13)
- [x] A1.15 Views (feature-tested; not yet checked in a browser)
- [x] A1.16 Seeders, factories and documentation (docs/ADMIN.md)
- [x] A1.T Tests written and all passing (93 new tests when written, full suite 1259 passed then; re-verified 2026-12-18: Module A1 suites 120 passed, 0 failed (930 assertions); full suite 1619 passed, 0 failed (7589 assertions))
- [x] A1.U Super Admin portal UI round (2026-12-12): admin layout with collapsible grouped sidebar, notification bell and page, registration approval (pending/approve/reject, enforced at sign-in and per request), user Manage/Inactive dialogs, confirmation dialogs instead of browser confirms, plan cards + Create plan dialog, grouped settings dialogs with one Save and no secrets, All projects Active/Inactive switch + summary dialog, labelled auto-submit filters with Reset and audit date validation, readable audit details, Alert settings page, back links. Subdomains/portals NOT built (documented in docs/ADMIN.md). Suite 1278 passed; Pint and PHPStan clean. Browser visual QA NOT done.
- [ ] A1.Q Manual QA checklist executed and defects fixed (not done: needs a browser run)
- [x] A1.D Docs updated (docs/ADMIN.md, DECISIONS, TRACEABILITY, README, docs/module-reports/module-a1.md)
- [ ] A1.G composer check green; committed; merged to main; tag pushed (committed and merged to main via PR #1; Pint, PHPStan and suite green; the milestone tag is not pushed yet)

## Module 14 — Final Integration and Release
- [ ] M14.1 Full clean install from scratch on a fresh clone (README steps only)
- [ ] M14.2 Entire suite green (Unit, Feature, Security) + `composer check`; test count and coverage summary recorded (target
- [ ] M14.3 End-to-end smoke scenario (below) passes manually **and** as an automated feature test with fakes.
- [ ] M14.4 Test cases TC-01…TC-26 (Appendix B) all executed; results table filled in `docs/TESTING.md`.
- [ ] M14.5 System/non-functional tests
- [ ] M14.6 Security re-run (Module 13 suite + `composer audit` + `npm audit` + ZAP baseline optional).
- [ ] M14.7 Requirement traceability matrix (§10) fully ticked, each FR/UC mapped to a passing test name.
- [ ] M14.8 Documentation complete
- [ ] M14.9 Production configuration verified with `php artisan app
- [ ] M14.10 Release

## Milestone log
| Module | Completed (date) | Tag | Commit | Tests (pass/total) | Notes |
|---|---|---|---|---|---|
| 0 — Setup | 2026-12-02 | module-00-complete | 93adaaf | 36/36 | Redis not installed (database drivers); gd/intl/sodium disabled |
| 1 — Users, roles, projects | 2026-12-03 | module-01-complete | 5d26148 | 297/297 | Invitation mail via log mailer by default (SMTP in .env for real delivery); UI redesign + Team entry decisions in DECISIONS.md |
| 2 — Website verification and crawler | 2026-12-03 | module-02-complete | 0ce959e | 696/696 | Real-fetcher QA against the fixture server matched ground truth; decisions in DECISIONS.md |

## Notes after milestones (2026-12-12)
- **Plan limit (data change, no code):** the Free plan's project limit was set to unlimited in the local database so owners and managers see the "New project" button again (it was hidden because each already owned 1 project on the 1-project Free plan from Module A1). `migrate:fresh --seed` resets it; edit it in Admin → Subscriptions.
- **Open items (as written 2026-12-12; Module 4 M4.Q/M4.G and Module 5 M5.Q/M5.G were closed afterwards, see their sections):** Module A1 open tasks remain. Task counts in the summary table were not recalculated by this update.

## Manual invitation links (2026-12-13, email service not connected; uncommitted)
Both flows work without email. No checklist item was ticked and the percentages above are unchanged (this extends finished Module 1 and Module A1 behaviour).
- **Workflow A, Project Owner invitation:** "Send invitation" now creates the invitation and shows the one-time link in a modal on the Team page (message, Copy link, "copied" confirmation, Close). "Resend" became "New link" (replaces the old link). The public `/invitations/{token}` page registers a new person (email read-only, Password, Confirm Password), creates the account, adds it to the project with the Owner's role, marks the invitation accepted and signs them in. Someone who already has an account signs in and accepts, as before.
- **Registration after Super Admin approval (revised 2026-12-13):** the first design (activation link) was withdrawn before it was ever migrated. Approved users now sign in and go straight to their dashboard. The "Verify your email" page appeared because `verified` routes need `email_verified_at`, which self-registered users never get without email. `User::hasVerifiedEmail()` now also returns true for an account a Super Admin approved; `email_verified_at` is not touched. Pending and rejected users still cannot sign in. No database change.
- **Tests:** full suite passes (see the final report of the task); new `ApprovedLoginTest` (5 cases); mail-based invitation tests were rewritten to read the link instead. Browser QA of the modal and pages: **not done**.
