# Module A1 — Platform Administration (Admin Module)

Date: 2026-12-11 to 2026-12-12 · Branch: `module/A1-platform-administration` (merged to `main` through PR #1) · Requirements: FR-46 … FR-52 · Built before Modules 5–13 at the user's explicit request (docs/DECISIONS.md, 2026-12-11).

## What was built
- **Super Admin as a platform role (A1.2–A1.4):** `users.is_super_admin`, separate from the four project roles. Migrations `2026_05_01_000001_create_admin_module_tables` and `2026_05_02_000001_add_approval_to_users_table`. Models: `AdminSetupToken`, `PlatformAlert`, `PlatformAlertPreference`, `PlatformProblem`, `Subscription`, `SubscriptionPlan`, `SystemSetting`. Enums: `ApprovalStatus`, `PlatformAlertType`, `PlatformProblemStatus`, `PlatformProblemType`, `SettingType`. `EnsureSuperAdmin` guards every `/admin` route (403 for everyone else).
- **First start (A1.3):** `php artisan admin:create` makes an account with an unusable password and prints a signed, single-use setup link at `/setup/admin/{token}` (24 h, token stored hashed). The existing `SuperAdminSeeder` still works. After sign-in a Super Admin goes to `/admin`.
- **User administration (A1.6, FR-47):** search and filter, activate, deactivate (ends sessions), delete, change a role in one project through `MembershipService`, unlock sign-in. Deletion is blocked for the last Owner of a project. Self-deactivation and self-deletion are refused.
- **System settings (A1.7, FR-48):** whitelisted, range-validated, resettable, audited; secrets stay in `.env` (decision D3). Overrides apply to work that starts after the change.
- **Subscriptions and limits (A1.8, A1.9, FR-49):** plan create/edit/deactivate, assignment now or from the next period (`subscriptions:apply-pending`, daily 00:30). Enforced limits: projects per account, pages per crawl, team members per project. No payments.
- **All projects (A1.10, FR-50):** read-only list and summary; each opening is audited (`admin.project_viewed`). A project can be switched Active/Inactive (`projects.deactivated_at`); an inactive project cannot be crawled and nothing is deleted.
- **Platform audit and problems (A1.11, A1.12, FR-51):** platform-wide audit log with filters, detail diff and audited CSV export, no write routes. Problems list with allow-listed actions only (`retry_failed_job`, `unlock_account`, `mark_waiting`, `mark_resolved`); error text is redacted.
- **Platform alerts (A1.13, FR-52):** job_failed, integration_error, security_event; grouped by fingerprint inside a window; in-app list, acknowledge/resolve, per-type in-app and email preferences; email to active Super Admins with a verified address.
- **Portal UI round (A1.U, 2026-12-12):** `admin-layout` with a collapsible grouped sidebar, notification bell and `/admin/notifications`, registration approval (pending, approve, reject, enforced at sign-in by `LoginRequest` and per request by `EnsureAccountActive`, email `RegistrationReviewed`), confirmation dialogs, plan cards, grouped settings dialogs with one Save and no secrets, filters with Reset, `/admin/alert-settings`, safe back links (`App\Support\AdminBack`).

The full feature description, settings registry and limits are in `docs/ADMIN.md`; decisions D1–D4 and the other A1 decisions are in `docs/DECISIONS.md`; requirement coverage is in `docs/TRACEABILITY.md`.

## Integration with earlier modules
Reuses `AuditLogger`, `MembershipService`, `PlanLimits` (extended), `App\Support\Csv` for the audit export, the project policies (unchanged, a Super Admin is still not a project member and gets 404 on project routes) and the design-system tokens. The profile page of Module 1 is reused for the Super Admin.

## Test results
Recorded when the work was finished: 93 new tests for A1 with the full suite at **1259 passed** (A1.T), and **1278 passed** after the portal UI round, with Pint and PHPStan clean. The suite has grown since (1349 passed on 2026-12-12 after the Module 6 frontend work, Pint and PHPStan clean). Re-verified 2026-12-18: Module A1 suites (`tests/Feature/Admin`, `tests/Unit/Admin`, `AdminAndSeedingTest`) 120 passed, 0 failed (930 assertions); full suite 1619 passed, 0 failed (7589 assertions). New tests cover access (every non-Super-Admin gets 403), user actions, settings, plans and limits, read-only projects and audit, problems and alerts.

## Not connected yet (documented, not built)
- Integration-expired problems wait for Module 5/11 events; the audit-chain integrity badge and the `audit:verify-chain` alert wait for Module 13; the CSV export uses `App\Support\Csv` until Module 12 adds `ExportService`. Audit event names are plain strings until Module 13 adds `AuditEvents`.
- FR-52 is partial: platform alerts exist, project alerts are Module 11 (TRACEABILITY marks it `[~]`).
- Plan limits for AI requests, competitors, recommendations and white-label belong to Extension E3.
- Separate subdomains or portals are **not** built; the steps to host `/admin` on its own host are documented in `docs/ADMIN.md`.

## Open points
- **A1.5** Super Admin profile: the existing profile page is reused, but the required tests (current password, duplicate email, weak password, cancel) are not written.
- **A1.Q** Manual browser QA has not been done; views are covered by feature tests only.
- **A1.G** The work is merged to `main` (PR #1), but the milestone tag has not been created or pushed; that is left to the project owner.
