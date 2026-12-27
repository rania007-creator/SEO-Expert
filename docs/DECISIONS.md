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
| 2026-12-06 | Audit charts (gauge, trend) are inline SVG Blade components, not Chart.js | No new dependency or Vite entry; works with the build limits of this machine and in both themes. |
| 2026-12-06 | A crawl with zero crawled pages has no score (null), not 0 or 100 | There is nothing to judge; the UI says so instead of showing a misleading number. |
| 2026-12-06 | Ignored and info issues are excluded from the score; ignoring is per issue and carried to later crawls | The team decided to accept them; they stay visible under the Ignored filter and can be reopened. |
| 2026-12-06 | Crawl-level facts (robots.txt state, sitemap checked and size) are stored in `crawls.site_facts` | Site-wide rules (ROBOTS_TXT_MISSING, SITEMAP_MISSING) need them and the crawler is the only one that sees them. |
| 2026-12-06 | Canonical targets that were not crawled are probed with a capped number of requests (`audit.max_canonical_probes`) | Detects a canonical that points to a dead page without turning the audit into a second crawl. |
| 2026-12-06 | A previous issue becomes `fixed` only if its page was crawled again | A shorter crawl must not report issues as fixed just because the page was not visited. |
| 2026-12-06 | `had_tracking_params` is recorded on `page_links` by the crawler | The URL is normalised before storing, so the audit could not see the original parameters later. |
| 2026-12-06 | Overall score is renormalised over groups that have rules; On-Page, Content and Authority show 'not available yet' | Honest partial score until Modules 4 and 7 add their rules. |
| 2026-12-06 | Audit exports reuse the formula-safe CSV rule of the crawl export and add JSON | Crawled text is untrusted; same protection everywhere. |
| 2026-12-08 | Decorative images (`alt=""`) are not reported; only a missing alt attribute is. The fixture's `images_without_alt` count is 1, not 2 | Guide M4.2. The fixture's second image is a decorative `alt=""`. |
| 2026-12-08 | Page keywords are stored per project by URL hash (`settings.page_keywords`) and copied onto `pages.target_keyword` by every audit run | Pages are per-crawl rows; the keyword must survive the next crawl. |
| 2026-12-08 | A project keyword applies to a page whose address contains all its words; a page keyword always wins | The guide gives no page mapping for project keywords; this avoids guessing which page targets which keyword. |
| 2026-12-08 | Page score = weighted share of applicable checks, warning = half credit, not-applicable checks left out | Guide says "weighted share of passed checks"; half credit for warnings keeps near-misses distinguishable. |
| 2026-12-08 | Near duplicates use 64-value MinHash of 5-word shingles with 16x4 LSH banding; oversized buckets (>200) are skipped | Scales without comparing every pair; identical text stays DUPLICATE_CONTENT. |
| 2026-12-08 | Info-level rules (SCHEMA_MISSING) have weight 0 | Info notes never lower the score (Module 3 rule). |
| 2026-12-11 | Module A1 (Admin) built now, before Modules 5–13, on branch `module/A1-platform-administration`, at the user's explicit request | Guide order (R2) puts it after Module 13. Parts that depend on Modules 5/11/12/13 are listed in docs/ADMIN.md as not yet connected. |
| 2026-12-11 | D1 accepted: read-only `/admin/projects` summary and platform audit; project routes stay closed to non-members | Guide default. |
| 2026-12-11 | D2 accepted: role change = correction of one membership via MembershipService (`role.changed`, `meta.by_super_admin`); deletion blocked for the last Owner of any project | Guide default. No separate `admin.user_role_changed` row, so one change = one audit row (TC-33). |
| 2026-12-11 | D3: secrets stay in `.env`; only non-secret settings are stored | Guide default. |
| 2026-12-11 | D4 accepted: plans/subscriptions tables now; three limits enforced; no payments | Guide default. |
| 2026-12-11 | Setup link route is `/setup/admin/{token}` and the project summary route uses `{target}` | Existing architecture tests require every `/admin` route to be Super Admin only and every `{project}` route to have `project.member`. |
| 2026-12-11 | `users.suspended_at` is added by Module A1 (the guide expected Module 13 to add it) | Module 13 does not exist yet. |
| 2026-12-11 | With no plan rows in the database nothing is limited; once PlanSeeder has run, accounts without a subscription use `free` | Keeps existing tests and unseeded databases unchanged. |
| 2026-12-11 | Audit event names are plain strings; `AuditEvents` class is left to Module 13 | Not created early (R2). |
| 2026-12-16 | Google connection = one `integrations` row per project (provider `google_search_console`); the GA4 property is `meta.ga_property` | One OAuth grant covers both APIs; avoids two copies of the tokens. |
| 2026-12-16 | `analytics_metrics` stores `kind` (total / landing / source / channel) + `dimension` instead of separate landing_page / source_medium columns | One table serves all four GA reports without a wide sparse row. |
| 2026-12-16 | Only the two read-only scopes are requested; the account e-mail is therefore not shown | Guide asks for an exact scope list; an e-mail scope would add a third. |
| 2026-12-16 | A property that does not match the project domain, is not listed, or has too low a permission level is refused on the server; changing a property deletes the old property's rows | Data of another website must never be mixed into a project. |
| 2026-12-16 | Search appearance is fetched per day, best effort | The dimension cannot be combined with others; its failure must not fail the main import. |
| 2026-12-18 | M11: a completed action whose later re-checks fail stays **Completed**; the failure is `verification_status = failed` plus a `verification_failed` alert | `completed → failed` is not an allowed Module 9 edge and the edge list is fixed by tests. The Action Center shows the failed verification clearly. |
| 2026-12-18 | M11: new verification values `pending` (written, waiting for the live page) and `reverted` (was verified, now gone) | Caches and CDNs often show the new value minutes later; an immediate "failed" would be wrong. |
| 2026-12-18 | M11: extra table `key_page_checks` (not in the guide's list) | Key-page problems between crawls must be remembered to raise and auto-resolve alerts. |
| 2026-12-18 | M11: e-mail defaults to critical alerts for owners and SEO managers only; in-app for everyone; the daily digest switch is stored on the user's `*` preference row | Avoids e-mail noise for editors and viewers; every user can change it. |
| 2026-12-18 | M11: `alerts.occurrences` counts new events (new week, new page set), not every hourly evaluation of the same condition | An hourly evaluator would otherwise inflate the count. |
| 2026-12-18 | M11: the existing unused `AlertType` enum was extended (5 new cases) instead of adding a second enum | No duplicate types. |
| 2026-12-18 | M11: traffic drop needs both a percentage drop and a statistical one (2 standard deviations of the 4-week baseline) and only complete 7-day windows | Weekend/seasonal noise must not raise alerts; missing days must not look like a drop. |
| 2026-12-26 | M12: report branding is stored in the existing `projects.settings` JSON under `report_branding`; no new column | Owner decision; no schema change for a handful of values. |
| 2026-12-26 | M12: a member's opt-in to scheduled-report e-mails is a Module 11 `alert_preferences` row with `type = report` (`email_enabled`, `in_app_enabled = false`); default off | Owner decision; Module 11 only reads `AlertType` values and `*`, so the row never changes alert behaviour. |
| 2026-12-26 | M12: the new `ExportService` (streamed CSV, BOM, formula protection through the existing `Csv` helper, 30/min per user) is used by the three new exports only; the eight existing CSV exports are unchanged apart from the rate limit on four of them | Owner decision 1(a): no rewrite of Modules 2–11; M12.8 is therefore partial. |
| 2026-12-26 | M12: the dashboard summary is refreshed by `CrawlCompleted` and by observers on `SyncRun` (success/partial), `MetricSnapshot` and `Action` (completed), debounced 30 s per project, queued after commit, unique per project, never throwing | Owner decision; Modules 2–11 are not edited. Module 4 finishes an audit with a query update (no model event), so `DashboardService::summary()` also recomputes when a crawl was analysed after the stored summary. |
| 2026-12-26 | M12: scheduled reports are e-mailed as a link to the authenticated Reports page, never as an attachment or a share link | Forwarding the e-mail gives nobody else access. |
| 2026-12-26 | M12: share tokens are 48 random characters, stored only as SHA-256; the link is shown once; a new link or a regenerate replaces the old one | Guide M12.6; a leaked database does not reveal working links. |
| 2026-12-26 | M12: the "Generated by SEO EXPERT" credit cannot be hidden (`seo.reports.can_hide_credit = false`) | The plan flag belongs to Extension E3, which does not exist yet. |
| 2026-12-26 | M12: PDF partials are named `*-pdf.blade.php` | Blade view names cannot contain an extra dot, and `DesignSystemTest` allows literal colours only in files ending `pdf.blade.php`. |
