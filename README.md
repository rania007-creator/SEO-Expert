# SEO EXPERT

AI-powered SEO analysis, strategy and automation SaaS (Laravel 12). Controlled automation:
rules find facts, AI explains them, humans decide, and nothing changes on a website without approval.

`ANALYZE → RECOMMEND → APPROVE → EXECUTE → VERIFY → MONITOR`

## Requirements
PHP 8.2+ (8.3 recommended), Composer 2, Node 20+, MySQL 8 / MariaDB 10.6+. Redis optional.

## Setup
```bash
composer install
cp .env.example .env && php artisan key:generate   # then set DB_USERNAME / DB_PASSWORD
php artisan migrate --seed
npm install && npm run build
composer dev        # server + queue worker + scheduler + vite
```
Windows notes (PHP/MySQL install, MySQL start script): `docs/ENVIRONMENT.md`.

## Tests and quality
```bash
composer check      # Pint + PHPStan (Larastan) + PHPUnit (Unit, Feature, Security)
```

## Features (by module)
| Module | Status |
|---|---|
| 0 Setup | done |
| 1 Users, roles, projects: registration/login with rate limits, four project roles, project CRUD, invitations, last-owner protection, project isolation, Super Admin user list, audit events | done |
| 2 Website verification and crawler: ownership proof (meta tag or file), polite robots-aware crawler with SSRF protection, sitemap comparison, link graph and orphan pages, progress UI, CSV export, scheduled re-crawls | done |
| 3 Technical SEO audit: rules engine with 21 technical and performance rules, severity and fix guidance, health score, issue lifecycle (new / fixed / regressed / ignored), filterable issue list, CSV and JSON export, per-project thresholds, optional PageSpeed | done |
| 4 On-page SEO and content analysis: 22 on-page and content rules, per-page SEO checklist and score (21 checks), heading outline, duplicate and near-duplicate detection, readability, rule-based search intent, target keywords (project and per page), suggested-fix text for every rule, On-Page tab with filters, CSV and PDF export | implemented, tests pass; manual QA and release tag open |
| 5 Google Search Console and Analytics: read-only OAuth (owner only), encrypted tokens with refresh/revoked handling, property choice with warnings, incremental daily sync (backfill, overlap, quota retry), performance explorer with compare and CSV export, Analytics, crawl-problem join and page-detail search panel; see `docs/INTEGRATIONS.md` | implemented, tests pass; needs Google credentials in `.env`; manual QA with a real account and release tag open |
| 6 Keywords, rankings and opportunities: keywords from Search Console queries (manual add, CSV import, tracking, tags, intent), daily ranking history, quick-win / low-CTR / declining / rising / cannibalization opportunities scored by impact x confidence x ease, filtered and paged keyword table, CSV export, optional Semrush / Ahrefs volume and difficulty (owner's own key; otherwise "not available"); `php artisan demo:seed-search-data {project}` for local demo data. Module 8 will consume the opportunities |
| 8 AI recommendations and content assistant (AI Assistant): provider-independent `LlmClient` (OpenAI-compatible and Anthropic adapters, fake in tests), validated recommendations from audit issues, opportunities and gaps with a rule-based fallback, content briefs from your own keyword, gap, competitor and page data, internal-link ideas, AI intent labels; suggestions only, never executed. Live AI needs `LLM_DRIVER`, `LLM_API_KEY` and `LLM_MODEL` and has not been verified; see `docs/module-reports/module-08.md` | in progress |
| 10 Website execution (WordPress and custom website API): approved Action Center changes are applied through the WordPress REST API (optional helper plugin) or a documented custom API, with the previous value stored first, one compare-and-set write, read-back, change log and rollback; owner-only encrypted connection, SSRF-guarded requests, optional HMAC signing; see `docs/module-reports/module-10.md`, `docs/CUSTOM_API.md` | implemented and merged, tests pass; only simulated websites tested (no live WordPress or custom API); manual QA and release tag open |
| 11 Verification, monitoring and alerts: every applied change is checked on the live page (again after 10 min, 1 h and 24 h, then guarded for 30 days); daily metric snapshots with charts and change markers; key-page checks between crawls; 14 alert rules with grouping, auto-resolve and storm protection; in-app and e-mail notifications with per-user preferences and a daily digest; see `docs/module-reports/module-11.md` | implemented and merged with Module 10, tests pass (full suite 1937); e-mail needs mail settings in `.env`; manual QA with a live website and release tag open |
| 12 Dashboard and report generation: SEO dashboard from a stored, background-refreshed summary (health, organic performance 7/28/90 days or custom range, priority issues, keywords, activity); PDF reports with 11 sections built on a queue, private download, expiring hashed share links, weekly/monthly schedules e-mailed as a link to opted-in members, basic branding with a checked and re-encoded logo; CSV exports for the dashboard, alerts and opportunities; see `docs/module-reports/module-12.md` | backend done on branch module/12-dashboard-reports (not committed); existing exports not migrated; manual QA open |
| A1 Platform administration: Super Admin area under `/admin` (users, settings, subscriptions and plan limits, read-only all-projects, platform audit, problems, alerts); see `docs/ADMIN.md` | in progress |
| 3–13 | see `PROGRESS.md` |

## Demo data (local only)
In `local`/`testing` environments `php artisan migrate:fresh --seed` creates these users (never in production), all with password `Password123!`:

| Email | Role |
|---|---|
| owner@demo.local | Account Owner of "Acme Store", Viewer in "Demo Blog" |
| manager@demo.local | SEO Manager in "Acme Store", Owner of "Demo Blog" |
| editor@demo.local | Editor in "Acme Store" |
| viewer@demo.local | Viewer in "Acme Store" |

A Super Admin is created only when `ADMIN_EMAIL` and `ADMIN_PASSWORD` are set in `.env` (read by the seeder only). Invitation mails are written to `storage/logs/laravel.log` (`MAIL_MAILER=log`).

## Structure and process
- Build plan: `CLAUDE_CODE_IMPLEMENTATION_GUIDE.md`; progress: `PROGRESS.md` (`php tools/progress.php`).
- Docs: `docs/` (ENVIRONMENT, DECISIONS, ARCHITECTURE, TESTING, API, TRACEABILITY, module reports).

## Credits
BS Software Engineering final year project, PMAS-Arid Agriculture University Rawalpindi (UIIT).
Students: Aqeela Irfan (23-ARID-781), Fizzah Fatima (23-ARID-796), Rania Asghar (23-ARID-853).
Supervisor: Muhammad Azhar.
