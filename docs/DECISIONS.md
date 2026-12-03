# Decisions log

| Date | Decision | Reason |
|---|---|---|
| 2026-12-02 | `larastan/larastan` instead of `nunomaduro/larastan` | The package was renamed upstream (guide §4.3 allows the maintained successor). |
| 2026-12-02 | Laravel Pint comes from the Laravel skeleton (already a dev dependency) | No separate require needed. |
| 2026-12-02 | Database queue/cache/session drivers locally | Redis is not available on this machine (§4.5 fallback). |
| 2026-12-02 | MySQL 8.4 run as a user process with a project-local data dir | No admin rights to install a Windows service; keeps everything inside `PROJECT_ROOT`. |
| 2026-12-02 | `gd`/`intl`/`sodium` PHP extensions disabled | Blocked by Windows Application Control on this machine. |
| 2026-12-02 | `User` implements `MustVerifyEmail` | Required by the email-verification gate (M1.3). |
| 2026-12-02 | `AlertType` values defined in Phase 0 | Guide lists the enum without values; set covers the alerts of Module 11. |
| 2026-12-02 | UI design system: CSS-variable tokens in `resources/css/app.css`, semantic Tailwind names (`bg-surface`, `text-ink`, `border-line`, `bg-action`), default Tailwind palette removed | One definition per colour per theme (exact hex from the design brief); a stray `gray-*`/`indigo-*` class cannot compile. `DesignSystemTest` asserts the hex values and scans views for raw palette classes. |
| 2026-12-02 | Light/dark toggle: `dark` class on `<html>`, saved in `localStorage`, system preference as default, applied by an inline script before first paint | No flash; works on guest and app layouts alike. |
| 2026-12-02 | No "Sign in with Google" button, no fake KPI dashboard, no sidebar links to unbuilt modules | None of these exist in the specification; a button or number that does nothing would mislead users. Sidebar entries are added as each module ships. |
| 2026-12-02 | Badge/alert tints are derived from the status colour with `color-mix()` | Keeps the exact status hex as the only source while giving readable soft backgrounds; badge text is mixed toward the theme text colour for contrast. |
| 2026-12-03 | Sidebar "Team" is always visible and opens `/team` (team page of the open/only owned project, a picker if several, an "Add Project" empty state if none) | Product-owner decision; team actions remain Owner-only and protected by `manageMembers` on every project route (guide M1.6). |
| 2026-12-03 | `StartCrawlJob` is merged into `CrawlStarter` | One place checks verification, the SSRF guard, the per-project lock and dispatches `RunCrawlJob`; a separate job added a queue hop with nothing to do. |
| 2026-12-03 | Sitemap-only URLs are crawled last, at depth 1 | They are seeds, not links; the real (link) depth is kept when a page is also reachable by links. |
| 2026-12-03 | A redirecting URL gets its own row with the first-hop status; the final URL is crawled as its own page and its body is reused | Redirects stay visible in reports without fetching the target twice. |
| 2026-12-03 | Redirect hops to other domains or robots-blocked URLs are not followed (`redirect_blocked`) | Crawls stay on the verified site and obey robots.txt (R11). |
| 2026-12-03 | Robots-blocked pages are stored with `blocked_by_robots=true`, never requested, and not counted in `pages_crawled` | Users can see what was skipped without any request being made. |
| 2026-12-03 | `is_indexable` = 2xx + HTML + no noindex (meta or X-Robots-Tag) + empty or self canonical | Single definition shared by the audit modules. |
| 2026-12-03 | Word count = visible text excluding script, style, noscript, template and head; an empty `alt` counts as no alt | Matches what a reader and a screen reader get. |
| 2026-12-03 | One unique `crawls.active_project_id` column is the per-project crawl lock | The database, not application code, guarantees one active crawl; the lock is released by every terminal state. |
| 2026-12-03 | `projects.verified_domain` is unique and only set while verified and Active | A domain can be verified by one project at a time; a lost verification frees it. |
| 2026-12-03 | Monthly re-check only unverifies on a definite missing proof, not on network errors or 5xx | A flaky site must not lose its verification. |
| 2026-12-03 | `CRAWLER_EXTRA_PORTS` extends the allowed ports (8081 locally and in tests) | Fixture site runs on 8081; production allows only 80/443. |
| 2026-12-03 | Binary asset extensions (images, css, js, pdf-like assets in links) are not fetched | Crawl budget goes to pages; documents linked as files are still recorded when reached by redirects or sitemaps. |
| 2026-12-03 | The crawl results are viewable while a project is unverified; only starting a crawl needs verification | Old results stay readable after a lost verification. |
| 2026-12-03 | CSV export prefixes cells starting with `= + - @` with an apostrophe | Crawled text is untrusted; prevents spreadsheet formula injection. |
| 2026-12-03 | Module 3 `issues.page_id` must be `nullOnDelete` | `crawl:prune` deletes page rows of old crawls but keeps issue summaries. |
