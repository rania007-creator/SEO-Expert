# Architecture

Thin controllers, service classes, adapters for every external system (interfaces in `App\Contracts`, fakes bound in the testing environment).

Pipeline: `ANALYZE → RECOMMEND → APPROVE → EXECUTE → VERIFY → MONITOR`.

See CLAUDE_CODE_IMPLEMENTATION_GUIDE.md §4.7 for the folder layout.

## Cross-cutting
- `App\Support\Clock`, `App\Support\Queues`, `App\Support\DomainNormalizer`
- `App\Enums\*` (backed string enums stored as strings)
- `config/seo.php` (thresholds, weights, limits, risk map)
- `App\Services\Audit\AuditLogger` + append-only `AuditLog` model (no foreign keys, update/delete throw). Pass `actor:` when the guard does not yet hold the user (login/logout events).

## Access control (Module 1)
- Roles live in `project_users.role` (`owner ⊃ seo_manager ⊃ editor ⊃ viewer`). `ProjectAccess` always reads the role from the database, never from the session.
- `ProjectPolicy` abilities map 1:1 to the permission matrix (`ProjectAccess::ABILITIES`).
- Route group `projects/{project}` uses `auth`, `verified`, `project.member`, `project.current`. `{project}` binding is scoped to the user's memberships (`Project::resolveRouteBinding`), so non-members get 404. `RouteArchitectureTest` fails if a project route lacks these middleware.
- `project.verified` guards features that need a verified website (crawl, integrations, execution).
- Super Admin is a flag on `users`; `/admin/*` only. It never bypasses project isolation.

## Services (Module 1)
| Service | Responsibility |
|---|---|
| `ProjectService` | create/update/delete projects, domain normalisation, verification reset on domain change |
| `MembershipService` | role change / remove / leave with last-owner protection (row lock in a transaction) |
| `InvitationService` | issue (hashed single-use token), resend, revoke, accept (email must match) |
| `PlanLimits` | hook for subscription limits (always allows until Extension E3) |

## Crawler (Module 2)
- **Flow:** `CrawlStarter` (verification check, SSRF check, per-project lock = unique `crawls.active_project_id`) -> `RunCrawlJob` on queue `crawl` -> `CrawlerService` (robots.txt, sitemap, breadth-first frontier, batches of `seo.crawler.batch_size` committed so a retry resumes) -> `LinkGraph` (link resolution, inbound counts, sitemap flags, orphans) -> `CrawlCompleted` event (Module 3 listens).
- **Fetching:** contract `HttpFetcher`; `HttpClientFetcher` follows redirects manually, checks every hop with `SsrfGuard` (private/reserved ranges, ports, credentials, DNS pinned with `CURLOPT_RESOLVE`), caps the body size, sends no cookies/auth. `FakeHttpFetcher` is bound in the testing environment, so tests never touch the network.
- **Parsing:** `UrlNormalizer`, `RobotsTxt`, `SitemapReader` (index, gzip, entity-safe), `PageParser` (DomCrawler).
- **Verification:** `WebsiteVerifier` (meta tag `seo-expert-verification` or `/seo-expert-verification-{token}.txt`), unique `projects.verified_domain`, monthly `verification:recheck`.
- **Scheduling:** `crawl:scheduled` (weekly/monthly per project), `crawl:prune` (raw page rows of old crawls), `verification:recheck`.
- **Routes:** `projects/{project}/verify`, `projects/{project}/crawls[...]` (see `routes/web.php`; every one has a row in `CrawlAuthorizationMatrixTest`).

## Technical audit (Module 3)
- **Flow:** `CrawlCompleted` -> `QueueCrawlAnalysis` listener -> `AnalyzeCrawlJob` (queue `crawl`, unique per crawl, 3 tries) -> `AuditRunner` -> `RuleEngine` (one failing rule never stops the others; failures are listed in `crawls.rule_errors`) -> `issues` + `crawl_scores`. Manual run: `php artisan audit:run {crawl} [--queue]`.
- **Rules registry:** `config('seo.rules.registry')` lists the rule classes; `config('seo.rules.catalog')` holds group, severity, weight and scope of every rule code; `config('seo.rules.thresholds')` the limits (a whitelist, `seo.rules.overridable`, can be overridden per project in Audit Settings). `RuleRegistry` is a singleton built from the registry.
- **Issues:** fingerprint = `sha1(rule_code|page_url_hash|discriminator)`; unique per crawl. Lifecycle across crawls: new = open, disappeared (page seen again) = previous row `fixed`, reappearing = open + `is_regression`, ignored decisions are carried over. The run is idempotent (delete and re-insert in one transaction).
- **Score:** group score = 100 x (1 - sum(weight x affected share)), clamped to 0..100; overall = weighted average of the groups that have rules (technical 0.30, performance 0.15 at this stage). Ignored and info issues do not count. A crawl without crawled pages has no score.
- **PageSpeed (optional):** contract `PageSpeedClient` (Null / Http / Fake). Without `PAGESPEED_API_KEY` nothing is requested.
- **Routes:** `projects/{project}/audit[...]` (every one has a row in `AuditAuthorizationMatrixTest`).

### How to add a rule in 5 steps
1. Create `app/Services/Audit/Rules/YourRule.php` extending `AbstractRule` (implement `code()`, `title()`, `explanation()`, `whyItMatters()`, `howToFix()` and `evaluate(CrawlContext $ctx)`, which yields `$this->forPage($page, [...evidence])` or `$this->forSite([...])`).
2. Add its code to `config/seo.php` -> `rules.catalog` (group, severity, weight 0-1, scope `page` or `site`).
3. Add the class to `rules.registry`. Add a new threshold to `rules.thresholds` (and `overridable`) if it needs one.
4. Write a test next to `tests/Feature/Audit/TechnicalRulesTest.php` using `BuildsAuditData` (a positive and a negative case).
5. Run `tools/test.ps1`: `ScoreCalculatorTest` checks the catalog and registry agree. Nothing else needs to change; the issue list, filters, exports and score pick the rule up.


## On-page and content analysis (Module 4)
- **Crawl side:** `PageParser` now also stores a MinHash `shingle_signature`, the first ~100 words (`intro_text`) and a Flesch `readability` (English pages with enough text only) on `pages`.
- **Rules:** 22 more classes in `app/Services/Audit/Rules` registered in `config('seo.rules.registry')` / `catalog` (groups `on_page` and `content`). `ScoreCalculator` needed no change: it reads groups from the registry. Duplicate-value rules share `DuplicateValueRule`.
- **Page level:** `app/Services/OnPage` — `SiteContext` (median words, shared titles/descriptions/texts), `PageAnalyzer` (21-check checklist, weights in `seo.onpage.check_weights`), `OnPageRunner` (copies keywords onto pages, scores pages, stores the summary in `crawls.site_facts.onpage`), `OnPageFilter`. `AuditRunner` calls the runner before and after the rules.
- **Content helpers:** `app/Services/Content` — `TextMetrics`, `MinHash`, `Keywords`, `IntentClassifier` (phrase lists in `seo.intent`).
- **Recommendations:** every `Rule` has `fallback()` (problem, why, steps, template) from `Recommendations::TEMPLATES`; shown on issue pages and the page checklist.
- **UI/routes:** `onpage.index|export|show|keyword`, `audit.keywords.update` (target keywords in Audit Settings). Page keyword: owner/manager/editor; project keywords: owner/manager.

## Google integration (Module 5)
- **Contracts and clients:** `app/Contracts/GoogleSearchConsole` and `GoogleAnalytics`; real clients `HttpSearchConsoleClient` / `HttpAnalyticsClient` (via `GoogleHttp`: auth, 401 refresh, quota, 5xx backoff); `FakeSearchConsole` / `FakeAnalytics` are bound in the testing environment (`AppServiceProvider::registerGoogle`), so no test can reach Google.
- **Services (`app/Services/Google`):** `GoogleOAuthService` (state, scopes, code exchange), `TokenManager`, `GoogleIntegrationService` (connect, properties, sync request, disconnect), `GoogleSyncService` + `SyncWindow` + `MetricNormalizer` (import), `SearchExplorer` / `AnalyticsExplorer` (aggregation), `GooglePageData` (data for the page).
- **Jobs and schedule:** `SyncGoogleDataJob` (queue `sync`), command `google:sync` (daily 05:00 in `routes/console.php`).
- **Routes:** `projects/{project}/google` (page) and `/google/{data,rows,status,export,connect,sync,properties,properties/refresh}`, `DELETE /google`; fixed callback `integrations/google/callback`. Details and security rules: `docs/INTEGRATIONS.md`.

## Keywords, rankings and opportunities (Module 6)
- **Data:** `keywords` (unique `(project_id, normalized)`, binary collation; 28-day and previous-28-day figures, best URL, intent, tags, optional provider volume/difficulty), `keyword_rankings` (one row per tracked keyword and day, unique `(keyword_id, date)`), `opportunities` (unique `(project_id, type, subject_hash)`). Models `Keyword`, `KeywordRanking`, `Opportunity`; `Project::keywords()` scope-binds the `{keyword}` route parameter.
- **Pipeline (`app/Services/Keywords`):** `KeywordSyncService` (queries above `min_impressions` become keywords, figures from `search_metrics`), `RankingSnapshotService` (idempotent daily history, 90-day backfill, last 10 days re-written), `OpportunityService` (detectors, scoring, upsert, stale rows removed), `RefreshKeywordsService` (runs the three in order). Entry points: `DetectOpportunitiesJob` (queue `sync`, dispatched after every successful/partial Google sync and by `keywords:refresh`, nightly 06:30), `Recalculate` button.
- **Detectors (pure, config thresholds in `config/seo.php` `keywords`):** `QuickWinDetector`, `LowCtrDetector`, `TrendAnalyzer` (declining / rising), `CannibalizationDetector`, `TopRankBuckets`; `BenchmarkCtr` (curve from `seo.opportunity`), `OpportunityScorer` (impact x confidence x ease, guide section 6.4).
- **Read side:** `KeywordExplorer` (page data, overview, filtered/sorted/paged table, detail, opportunity list); `KeywordsController` serves the page and JSON/CSV endpoints; write routes need `manage` (owner, SEO manager), provider connection needs `administer` (owner). Rate limiter `keywords` (per user, project and route).
- **Providers (`app/Services/Keywords/Providers`):** contract `App\Contracts\KeywordDataProvider`; `SemrushProvider`, `AhrefsProvider` (Http, covered with `Http::fake()` only), `FakeKeywordDataProvider`; `KeywordProviderManager` stores the owner's API key encrypted in `integrations` (one provider per project) and `KeywordMetricsService` / `EnrichKeywordsJob` fill volume and difficulty. No provider: the figures stay null ("not available").
- **Commands:** `keywords:refresh`, `demo:seed-search-data {project}` (synthetic Search Console rows, empty local projects only).
- **Links:** the crawl page detail lists the keywords and opportunities of that page (`PageController`).
