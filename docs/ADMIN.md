# Platform administration (Module A1)

The Super Admin is a **platform** role (`users.is_super_admin`), separate from the four project roles. It manages the platform; it never gains access to project content.

## What a Super Admin can do (`/admin`, FR-46 … FR-52)
| Area | Page | Notes |
|---|---|---|
| Home | `/admin` | counts of users, projects, open problems and alerts |
| Users | `/admin/users` | search/filter; activate, deactivate (ends sessions), delete, change a role in one project, unlock sign-in. Destructive actions need confirmation. |
| System settings | `/admin/settings` | whitelisted settings only, range-validated, reset to default, audited |
| Subscriptions | `/admin/subscriptions` | create/edit/deactivate plans, assign a plan now or from the next period |
| All projects | `/admin/projects` | **read-only** list and summary; each opening is audited (`admin.project_viewed`) |
| Audit log | `/admin/audit` | platform-wide, filters, detail diff, CSV export (audited). No write routes. |
| Problems | `/admin/problems` | failed jobs, expired integrations, locked accounts, repeated errors; allow-listed actions |
| Alerts | `/admin/alerts` | in-app list, acknowledge/resolve, per-type in-app/email preferences, bell in the header |

## What a Super Admin cannot do
- Open any `/projects/{project}/...` page without being a member (404, unchanged isolation).
- Approve, execute or edit actions, recommendations or website content.
- Create another Super Admin or change the flag from the UI (`php artisan admin:create`, or the seeder).
- Deactivate or delete their own account.
- Change secrets: `ai.api_key` and `mail.smtp_password` stay in `.env` (decision D3).

## First start
`php artisan admin:create someone@example.com --name="Name"` creates an account with an unusable password and prints a signed, single-use link (valid 24 h, token stored hashed) at `/setup/admin/{token}`. The link lives outside `/admin` on purpose. The existing `SuperAdminSeeder` (ADMIN_EMAIL/ADMIN_PASSWORD) still works. After sign-in a Super Admin is sent to `/admin`, everyone else to the project list.

## Settings registry (`config/seo.admin_settings`)
crawler.max_pages (10–5000), crawler.max_depth (1–10), crawler.delay_ms (100–10000), alerts.email_enabled, alerts.grouping_window_minutes (5–1440), mail.from_name, mail.from_address, ai.driver (fake|openai|anthropic), ai.model, ai.base_url (https), ai.daily_request_limit (0–100000).
Resolution: database override → `.env`/config. Overrides are copied into config when a request, command or queued job **starts**, so a change reaches new work only. Never in the registry: robots.txt obedience, SSRF settings, private hosts, risk map, approval flags, audit settings, encryption keys.

## Plan limits (enforced)
Projects per account, pages per crawl, team members per project (accepted + pending invitations, plan of the project's owner). Accounts without a subscription use the `free` plan; if no plan rows exist at all nothing is limited. Lowering a limit never deletes data; creating more is blocked. AI requests, competitors, recommendations and white-label limits stay in Extension E3. No payments.

## Problem actions
`retry_failed_job` (queues crawl, sync, ai, reports, default only; never `execution`, never Execute/Rollback jobs), `unlock_account`, `mark_waiting`, `mark_resolved`. A failing action leaves the problem open and shows the error. Error text is redacted.

## Platform alerts
Types: job_failed, integration_error, security_event. Same fingerprint inside the grouping window is counted, not repeated; a storm cap folds excess alerts. Email goes to active Super Admins with a verified address whose preference allows it, queued on `default` (3 tries, backoff 60/300/900 s). Emails contain type, time, short message and a link only.

## Scheduler
`subscriptions:apply-pending` daily 00:30, `withoutOverlapping()->onOneServer()`.

## Not yet connected (later modules)
Integration-expired problems (`PlatformProblemService::recordExpiredIntegration`) await Module 5/11 events; the audit-chain integrity badge and `audit:verify-chain` alert await Module 13; CSV export uses `App\Support\Csv` until Module 12 adds `ExportService`.

## Super Admin portal (UI round, December 2026)

**Layout.** Every `/admin/*` page uses `resources/views/components/admin-layout.blade.php`: a collapsible sidebar (state kept in the browser), three groups (Dashboard, Operations, Administration), the profile pinned at the bottom, a notification bell and the account menu. Normal accounts keep `layouts/app`. The Super Admin sidebar has no Projects, Crawl & Audit or Team entries; `/dashboard` sends a Super Admin to `/admin`. A Super Admin cannot create projects (policy) or start crawls (`CrawlStarter`).

**Registration approval.** `users.approval_status` is `pending | approved | rejected`; existing accounts and every account made by a factory, seeder or admin command are `approved`. Self-registration creates `pending` and does not sign in. Enforcement is server side in `LoginRequest` (sign-in) and `EnsureAccountActive` (open sessions). Approve/Reject (`admin.users.approve|reject`, confirmation required) are audited, email the person (`RegistrationReviewed`) and are the only way to change the state. Each Super Admin gets an in-app notification (`AdminNotifier`, Laravel's `notifications` table) with a link to the account.

**Notifications.** Bell dropdown (latest 6, unread dot, Mark all as read, detail dialog) and the page `/admin/notifications` (all / unread, mark read, delete). Platform alerts also create a notification when the admin's preference "In the application" is on. Alert preferences moved to `/admin/alert-settings`.

**Project switch.** `projects.deactivated_at`: Active/Inactive from the All projects action menu (confirmed, audited). An inactive project cannot be crawled; nothing is deleted.

**System settings.** One dialog per group, one Save at the bottom (`PATCH /admin/settings`, all-or-nothing). Secrets are not sent to the page; they stay in `.env`.

**Back links.** Detail pages get `?back=/admin/...` from the list they were opened from (`App\Support\AdminBack`): only an absolute `/admin` path is accepted, otherwise the parent list is used.

### Subdomains (documentation only, not implemented)
The application is one Laravel app with one login and no vendor/driver roles, so no separate portals were built. To serve the administration on its own host later:
1. DNS: an `A`/`CNAME` record `admin.<your-domain>` pointing at the same web server; a certificate that covers it (wildcard or SAN).
2. Web server: a second virtual host for `admin.<your-domain>` with the same document root (`public/`).
3. Laravel: put the `/admin` route group in `Route::domain('admin.<your-domain>')`, set `SESSION_DOMAIN=.<your-domain>` only if one login must be shared, and redirect `/admin` on the main host to the admin host. Keep `super_admin` middleware: the host is a convenience, never the permission check.
4. Update `APP_URL`, trusted proxies/hosts and the signed setup-link host.
