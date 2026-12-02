# Module 1 — User, Role and Project Management

Date: 2026-12-02 · Branch: `module/01-users-roles-projects` · Requirements: FR-01–05, FR-44 (permission checks), FR-43 (Module 1 audit events) · Use cases UC-01, UC-09, UC-10.

## What was built
- **Data (M1.1/M1.2):** `users` extended (`is_super_admin`, `timezone`, `last_login_at`); `projects`, `project_users`, `project_invitations`; models, enums (`Role`, `BusinessType`, `ProjectStatus`), factories, `Project::scopeVisibleTo`, scoped route-model binding (non-members get 404).
- **Auth hardening (M1.3):** password rule (min 10, mixed case, numbers), rate limits (login 5/min per email+IP → 429, register 10/h, password reset 5/h, invitations 20/h), `last_login_at`, secure/http-only/lax session cookie config, profile timezone, email re-verification on change.
- **Access layer (M1.4):** `ProjectAccess` (role read from DB on every call), `ProjectPolicy` with `view/edit/manage/approve/administer/manageMembers/viewAuditLog`, middleware `project.member`, `project.verified`, `project.current`, `super_admin`, project switcher.
- **Projects (M1.5):** list/search/paginate, create, settings, delete with typed-name confirmation, `DomainNormalizer` (IDN, IP/localhost/reserved-TLD rejection, credentials, schemes), unique `(owner, domain)`, domain change clears verification.
- **Team (M1.6):** invitations (hashed single-use token, 7 days, resend, revoke), accept flow with email match, role change, remove, leave, last-owner protection (row-locked), ownership transfer by promote-then-demote.
- **Super Admin (M1.7):** `/admin/users` read-only list, no project access; `SuperAdminSeeder` from `ADMIN_EMAIL`/`ADMIN_PASSWORD`.
- **Audit (M1.8):** `user.registered/login/logout/password_changed/deleted`, `project.created/updated/deleted`, `member.invited/invitation_accepted/invitation_revoked/removed/left`, `role.changed`.
- **Views (M1.9), plan hook (M1.10), seeders (M1.11):** responsive Blade views, `PlanLimits::allows()` called on project creation, `DemoSeeder`.

## Defects found by testing and fixed (all have regression tests)
| # | Defect | Fix |
|---|---|---|
| 1 | Login audit rows had no `user_id` (Laravel fires `Login` before the guard holds the user) | `AuditLogger::log(..., actor:)`, listeners pass the user explicitly |
| 2 | Deleting an owner's account cascaded (`projects.owner_id`) and destroyed a shared project that still had another Owner | Project is reassigned to the remaining Owner first; deletion is blocked if the user is the only Owner of a project with other members |
| 3 | `Project::roleFor()` threw a `TypeError` (value already cast to enum) | Handle enum or string |
| 4 | Breeze's own tests used weak passwords / no timezone | Updated to the new rules |

## Cloud code review (ultrareview) — all findings addressed, each with a regression test
| Finding | Resolution |
|---|---|
| `projects.owner_id` not moved when the creator leaves, is removed or is demoted (dangling ownership, blocked domain, memberless projects) | `MembershipService::transferOwnerPointer` runs inside the locked transaction for leave/remove/demote and for account deletion; refuses (rolled back) if every remaining Owner already has a project for the same domain |
| Account deletion could hit the `(owner_id, domain)` unique index (HTTP 500, partial state) and ran without the membership lock | New `AccountService`: one transaction, rows locked in a fixed order, clash handled as a clean validation error, solo projects deleted explicitly |
| (found while fixing) deleting the user model and then logging out re-inserted the account | Delete by query inside the service |
| `www.127.0.0.1`, hex and fullwidth-digit hosts bypassed the private-host guard | IP/localhost check re-run on the canonical host; numeric endings rejected |
| Owner-controlled project name rendered as Markdown (links/images) in invitation mail | `Markdown::withSecuredEncoding()` |
| Audit write failure or invalid UTF-8 User-Agent turned login/logout/registration into a 500 | UTF-8 scrubbing + `AuditLogger::logSafely` for auth events |
| Invitation token rotated/revoked before delivery; mail failure left no working link | Mail is sent inside the transaction; failure rolls back and shows an error |
| `migrate --seed` created known-password demo accounts everywhere | `DemoSeeder` only in `local`/`testing` |
| `SuperAdminSeeder` read `env()` (null after `config:cache`) | Reads `config('seo.admin.*')`, warns when unset |
| Two stacked login limiters (success counted, no Lockout event) | Single limiter in `LoginRequest`: only failures count, 429 + `Retry-After`, `Lockout` event fires |

## Test results
- Suite: **288 passed / 288**, 983 assertions (`composer check`: Pint clean, PHPStan level 5 clean).
- Breakdown: Unit 61 (domain normalizer table tests, role hierarchy, token/expiry, queues/clock/config) · Feature 210 (auth hardening 15, projects 16, team 24, authorization matrix 81 incl. 77 route×actor cases, isolation 9, audit 8, admin/seeding 7, route architecture 4, plus Breeze and Phase 0 tests) · Security 13 (CSRF on every state-changing route, XSS escaping on 7 pages, SQL-injection strings, mass assignment, secret leakage, no plaintext invitation token in any table, cookie flags, guest access).
- Performance sanity: project list with 5,000 projects runs in ≤ 12 queries.

## Manual QA (executed over real HTTP against `php artisan serve`, real sessions and CSRF)
Login without CSRF → 419; owner login; list shows only own projects with role badges; create project → redirect; invitation mail written to `storage/logs`; project name containing `<b>` is escaped; Viewer gets 200 on project, 403 on settings/team/admin, 404 on a foreign project; guest redirected to login; unknown URL → custom 404; cookies are `httponly; samesite=lax`.

**Not performed:** visual check in a real browser at desktop and mobile widths, and keyboard-only walkthrough (no browser attached in this session). The layout is Tailwind responsive with labelled form controls; please run the manual checklist from the guide (§7 Module 1) once in your browser.

## Notes
- `tools/start-mysql.ps1` must be run with `powershell -ExecutionPolicy Bypass -File tools/start-mysql.ps1` (default policy blocks scripts).
- `CRAWLER_ALLOW_PRIVATE_HOSTS=true` in the local `.env` lets private hosts be used as project websites (needed for the local fixture site in Module 2); it is `false` in `.env.example`.

## UI redesign (design brief + reference screenshots)
Centralised colour tokens (light, dark, status), new app shell (sidebar with icons, top bar with project switcher, theme toggle, user menu), split-screen auth pages, card/table/badge/form components, restyled pagination and error pages, responsive down to 390 px. Functionality is unchanged; 4 new tests (`DesignSystemTest`). Checked by rendering the real pages to screenshots in light and dark at desktop and 390 px widths; a real-browser pass by the project team is still the Module 1 sign-off.
