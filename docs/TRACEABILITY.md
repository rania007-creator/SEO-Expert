# Requirement traceability

Tick a box only when the named test passes. Test names are under `tests/` (Unit, Feature, Security). Updated per module.

| Done | ID | Requirement (short) | Module(s) | Priority | Tests |
|:-:|---|---|---|---|---|
| [x] | FR-01 | Register, log in, log out securely | 1 | H | Auth\AuthHardeningTest::test_tc01_register_with_valid_data_creates_user_and_logs_in; Auth\AuthHardeningTest::test_tc03_wrong_password_six_times_is_rate_limited; AuditEventsTest::test_user_registered_login_logout |
| [x] | FR-02 | Roles Account Owner / SEO Manager / Editor / Viewer | 1 (+13 audit) | H | Unit\RoleTest; Projects\AuthorizationMatrixTest (77 cases); Projects\TeamManagementTest::test_change_role_and_remove_member |
| [x] | FR-03 | Owner creates projects (one website each) | 1 | H | Projects\ProjectManagementTest::test_fr03_owner_creates_project_with_normalized_domain_and_owner_membership; Unit\DomainNormalizerTest |
| [x] | FR-04 | Owner invites users, assigns/changes roles | 1 | H | Projects\TeamManagementTest (invite, accept, expire, revoke, role change, last owner) |
| [x] | FR-05 | Data isolation per project membership | 1 (+13 sweep) | H | Projects\ProjectIsolationTest; Feature\RouteArchitectureTest |
| [x] | FR-06 | Verify ownership before crawl/execution | 2 (gating in 5, 10) | H | Crawler\VerificationTest (TC-06 meta + file, TC-25, uniqueness, recheck); Crawler\CrawlHttpTest::test_tc07_*; Crawler\CrawlAuthorizationMatrixTest |
| [x] | FR-07 | Crawl verified site within page/depth limits | 2 | H | Crawler\CrawlerServiceTest::test_fr07_max_pages_is_honoured_exactly / max_depth; Crawler\FixtureCrawlTest |
| [x] | FR-08 | Obey robots.txt, rate limits | 2 | H | Crawler\CrawlerServiceTest::test_tc08_robots_disallowed_pages_are_never_requested, crawl-delay tests; Unit\Crawler\RobotsTxtTest |
| [x] | FR-09 | Record URL, status, title, meta, headings, canonical, robots, links, images/alt | 2 | H | Unit\Crawler\PageParserTest; Crawler\FixtureCrawlTest (ground truth in tests/Fixtures/expected-issues.json) |
| [x] | FR-10 | Crawls as background jobs with progress | 2 | M | Crawler\CrawlHttpTest (queue, progress, cancel, job failure); Crawler\CrawlerServiceTest (cancel, resume) |
| [x] | FR-11 | Read XML sitemaps, compare with crawl | 2, 3 | M | Unit\Crawler\SitemapReaderTest; Crawler\LinkGraphTest; Crawler\FixtureCrawlTest |
| [x] | FR-12 | Detect broken links, redirect chains, server errors, missing/blocked pages | 3 | H | Audit\TechnicalRulesTest; Audit\AuditLifecycleTest; Audit\AuditGroundTruthTest (TC-09, TC-10) |
| [ ] | FR-13 | Missing/duplicate/short/long titles and meta descriptions | 4 | H | |
| [ ] | FR-14 | Missing/multiple H1, poor heading structure | 4 | M | |
| [ ] | FR-15 | Images without alt text | 4 | M | |
| [x] | FR-16 | Canonical, noindex, robots problems | 3 (page view in 4) | H | Audit\TechnicalRulesTest (noindex, canonical, robots rules); Audit\AuditGroundTruthTest |
| [ ] | FR-17 | Severity + health score (technical, on-page, content) | 3, 4 | H | Technical + performance part done: Unit\Audit\ScoreCalculatorTest; Audit\AuditLifecycleTest. On-page and content part: Module 4 |
| [ ] | FR-18 | Filterable, searchable audit results | 3, 4 | M | Technical part done: Audit\AuditUiTest (filters, search, sort, pagination, export); Audit\AuditSecurityTest. On-page part: Module 4 |
| [ ] | FR-19 | GSC via OAuth 2.0; import queries, pages, clicks, impressions, CTR, position | 5 | H | |
| [ ] | FR-20 | Google Analytics: users, sessions, engagement, conversions | 5 | M | |
| [ ] | FR-21 | Encrypted tokens, refresh when needed | 5 | H | |
| [ ] | FR-22 | Quick-win keywords | 6 | H | |
| [ ] | FR-23 | Track keyword ranking changes over time | 6, 11 | M | |
| [ ] | FR-24 | Optional keyword/competitor/backlink data from SEO-tool APIs | 6, 7 | L | |
| [ ] | FR-25 | Basic competitor and content gap analysis | 7 | L | |
| [ ] | FR-26 | Structured findings to LLM via provider-independent layer | 8 | H | |
| [ ] | FR-27 | Explain issues: evidence, impact, solution | 8 | H | |
| [ ] | FR-28 | Titles, meta descriptions, content suggestions, intent labels, internal links | 8 (+4, 6) | M | |
| [ ] | FR-29 | Priority, impact, difficulty, confidence, automation level, opportunity score | 8 (+6) | H | |
| [ ] | FR-30 | Validate AI output structure; reject invalid | 8 | H | |
| [ ] | FR-31 | Label AI content as suggestion needing review | 8, 9 | H | |
| [ ] | FR-32 | Action Center lists actions with status | 9 | H | |
| [ ] | FR-33 | Approve, reject, edit, schedule, assign | 9 | H | |
| [ ] | FR-34 | Explicit confirmation for high-risk actions | 9, 10 | H | |
| [ ] | FR-35 | Apply approved changes via WordPress REST API / custom API | 10 | H | |
| [ ] | FR-36 | Store previous value; restore | 9, 10 | M | |
| [ ] | FR-37 | Verify executed change by re-checking live page | 10, 11 | H | |
| [ ] | FR-38 | Execute in background jobs; limited retries | 9, 10, 11 | M | |
| [ ] | FR-39 | Monitor rankings, clicks, impressions, traffic | 11 (+5, 6) | H | |
| [ ] | FR-40 | Alerts (server errors, ranking drops, failed actions) | 11 | M | |
| [ ] | FR-41 | Dashboard: score, trends, priority issues, keywords, recent actions | 12 | H | |
| [ ] | FR-42 | Downloadable PDF reports; scheduled reports | 12 | M | |
| [ ] | FR-43 | Audit log with user, time, before/after | 13 (+1…12 events) | H | _partial:_ events of Module 1 covered by AuditEventsTest; UI and completeness in Module 13 |
| [ ] | FR-44 | Server-side role permission checks on every request | 1, 13 | H | _partial:_ Module 1 routes covered by AuthorizationMatrixTest + RouteArchitectureTest; later modules add rows |
| [ ] | FR-45 | Export data (e.g. audit results) as files | 3, 12, 13 | L | _partial:_ crawl CSV: Crawler\CrawlHttpTest::test_csv_export_content_and_formula_injection_guard; |

| Done | Use case | Meaning | Module(s) | Tests |
|:-:|---|---|---|---|
| [x] | UC-01 | Log in / open projects | 1 | Projects\ProjectManagementTest::test_project_list_shows_only_my_projects_with_role_badge_and_paginates |
| [x] | UC-02 | Verify website ownership | 2 | Crawler\VerificationTest |
| [ ] | UC-03 | Crawl website and view audit | 2, 3, 4 | _partial:_ crawl part in Module 2: Crawler\CrawlHttpTest, FixtureCrawlTest; audit in 3, 4 |
| [ ] | UC-04 | Connect Google Search Console / Analytics | 5 | |
| [ ] | UC-05 | View AI recommendations | 8 | |
| [ ] | UC-06 | Approve / edit / reject / schedule action | 9 | |
| [ ] | UC-07 | Execute and verify change | 10, 11 | |
| [ ] | UC-08 | Generate report | 12 | |
| [ ] | UC-09 | Manage users and roles | 1, 13 | _partial:_ Projects\TeamManagementTest; audit-log UI in Module 13 |
| [x] | UC-10 | Register account | 1 | Auth\AuthHardeningTest::test_tc01_register_with_valid_data_creates_user_and_logs_in |
| [ ] | UC-11 | Generate recommendations | 8 | |
| [ ] | UC-12 | Analyze keywords / opportunities | 6, 7 | |
| [ ] | UC-13 | Receive alerts | 11 | |
| [ ] | UC-14 | View audit log | 13 | |
| [ ] | UC-15 | AI content suggestions | 8 | |

## Module A1 — Admin (added 2026-12-11)
| Done | Requirement | Module | Test |
|---|---|---|---|
| [x] | FR-46 Super Admin separate from project roles | A1 | Admin\AdminAccessTest |
| [x] | FR-47 manage users and roles (TC-32, TC-33) | A1 | Admin\AdminUsersTest, AdminAccessTest::test_every_non_super_admin_gets_403... |
| [x] | FR-48 system settings (TC-33) | A1 | Admin\AdminSettingsTest, Unit\Admin\SettingsRepositoryTest |
| [x] | FR-49 subscriptions and 3 enforced limits | A1 | Admin\AdminSubscriptionsTest, Unit\Admin\PlanLimitsTest |
| [x] | FR-50 all projects read-only (TC-35) | A1 | Admin\AdminProjectsAndAuditTest |
| [x] | FR-51 platform audit and problems | A1 | AdminProjectsAndAuditTest, AdminProblemsAndAlertsTest |
| [~] | FR-52 platform alerts by email (TC-34) | A1 | AdminProblemsAndAlertsTest (project alerts are Module 11) |
