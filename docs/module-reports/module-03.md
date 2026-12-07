# Module 3 — Technical SEO Audit

Date: 2026-12-06 · Branch: `module/03-technical-audit` · Requirements: FR-12, FR-16, FR-17 and FR-18 (technical and performance part), FR-11 (sitemap comparison issues), FR-45 (audit export) · Use cases UC-03 (audit part).

## What was built
- **Data (M3.1):** migration `2026_03_01_000001_create_audit_tables` — `issues` (unique per crawl + fingerprint), `crawl_scores`, `notifications`; new columns `crawls.site_facts/analysis_status/analysis_error/analyzed_at/rule_errors`, `page_links.had_tracking_params`, `pages.page_metrics`. Models `Issue`, `CrawlScore`; enums `IssueStatus`, `AnalysisStatus`.
- **Rules engine (M3.2):** `Rule` interface, `AbstractRule`, `RuleRegistry` (from `config/seo.php`), `CrawlContext` (cursor-based page access, thresholds with per-project overrides, capped canonical probes), `RuleEngine` (per-rule failure isolation), `IssueData`, stable fingerprint.
- **Rules (M3.3):** 21 classes in `app/Services/Audit/Rules` — HTTP 5xx/4xx, broken internal link, redirect chain/loop, noindex, blocked by robots, canonical missing/other/broken, HTTPS, mixed content, orphan, deep page, sitemap missing/URL error, robots.txt missing, duplicate URL parameters, slow response, large HTML, too many resources. Each carries a plain-language explanation, why it matters and how to fix it.
- **Score (M3.4):** `ScoreCalculator` per group and overall (technical 0.30, performance 0.15 so far), 0 pages = no score.
- **Job (M3.5):** `QueueCrawlAnalysis` listener, `AnalyzeCrawlJob`, `AuditRunner` (idempotent; issue lifecycle new / fixed / regressed / ignored), `php artisan audit:run`.
- **Performance (M3.6):** response time, HTML size and resource-count rules; optional PageSpeed Insights (`PageSpeedClient`: Null / Http / Fake), Core Web Vitals on the overview and page detail.
- **UI (M3.7):** Audit Overview (gauge, group scores, severity counts, trend, top issue types), Issues (filters, search, sort, pagination), issue type detail (explanation, evidence, ignore / reopen, bulk), CSV and JSON export, tabs on the crawl pages, issues panel on the page detail.
- **Events and notifications (M3.8):** audit events `audit.requested`, `audit.completed`, `issue.ignored`, `issue.reopened`, `audit.settings_updated`; database notification to owner and SEO managers when an audit completes.
- **Config (M3.9):** `seo.rules.*` and a per-project override of a validated whitelist of thresholds (Audit Settings).

## Defects found by testing and fixed
| # | Defect | Fix |
|---|---|---|
| 1 | Container recursion between `PageSpeedClient` and the fake (memory exhausted) | Bind the contract to a fresh fake in testing |
| 2 | Broken-link evidence listed the page itself and repeated linking pages | Exclude self links, group by linking page |
| 3 | Issue list view called `IssueGroup::from()` on an enum (500) | Use the cast enum directly |
| 4 | Crawl show view had an unbalanced `@if` | Rewrote the audit panel block |
| 5 | Gauge used `stroke-neutral`, flagged by the design-system test | `stroke-muted` |
| 6 | PHPStan: mid-line `@return` tags ignored, wrong collection generics, nullsafe on non-null | Docblocks and types corrected |

## Test results
- Suite: **962 passed / 962**, 3404 assertions (Module 2 ended at 696). `composer check` parts run separately: Pint clean, PHPStan clean, `npm run build` OK.
- New in this module: rule tests (positive and negative per rule), score calculator (guide example 50 pages / 5 server errors = 94), fingerprint and filter units, lifecycle, ground truth on the fixture site (TC-09) and fix-and-recrawl (TC-10), job / listener / failure / notification, UI, security (isolation, XSS, SQL-injection strings, mass assignment, CSRF), settings, PageSpeed, and an authorization matrix of 12 routes x 7 actors.

## Manual QA (M3.Q) and follow-up fixes
The module was tested by hand in the browser after the first build. Defects found and fixed:
- Dev database lacked the Module 3 migration (crawls failed with an unknown column): migration applied.
- Back navigation from an issue type, Crawl Details and Page Details was hardcoded or Referer based: replaced by a validated `back` parameter (`App\Support\BackLink`), with fixed fallbacks and scroll restoration.
- Internal issue codes were visible in the Issue Types table and the issue page subtitle: removed.
- SEO Health Score card layout, filters that needed an Apply button (now apply on change), Audit Settings validation (digit-only inputs, digit limit and range as separate rules, per-field red border and message).
- Page Details cards got tinted headers (info, success, warning, neutral tones).
- Filters are shown on every issue type page, including whole-website issues.

Open point: the Audit Overview Issue Types links were reported as not clickable; they render as links in every test and could not be reproduced (a stale Vite dev server, `public/hot`, is the likely cause).
