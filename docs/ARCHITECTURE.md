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
