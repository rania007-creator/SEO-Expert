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
