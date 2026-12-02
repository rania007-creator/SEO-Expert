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
