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
