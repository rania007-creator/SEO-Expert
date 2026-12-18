# Module 9 — static frontend (SEO Action Center and Approval)

**Status (2026-12-18): connected to the backend.** The sample data and static preview described below were replaced by the real Module 9 backend (see `docs/module-reports/module-09.md`). The data shape (`$ac`) below is unchanged and is now built by `App\Services\Actions\ActionExplorer`; `meta` also carries `can_edit`, `can_decide`, `user_id`, `user_name`, `confirm_phrase`, `pagination`, `query`, `counts`, `board_counts`, `high_risk_waiting`; `actions` is **one page** of rows (server-side search/filter/sort/paging via `ActionQuery`), with extra `awaiting`, `board` and `activity` sections, and each action carries `execution_message`, `verification`, `runs`, `reject_reason`, `approved_by`. The text below is kept as the original frontend record.

- `routes/web.php`: `GET /projects/{project}/actions` (`actions.index`), inside the existing project-scoped group (`project.member`, `project.current`) with `project.verified` (same as Google Data, Keywords, Competitors and AI Assistant), and `GET /actions` (`actions.overview`) for the project-less sidebar entry.
- `app/Http/Controllers/Actions/ActionCenterPreviewController.php`: `authorize('view', $project)` and renders the view. No queries, no logic.
- `app/Http/Controllers/Integrations/ProjectEntryController.php`: one added `actions()` method that calls the existing `enter()` (redirect to the current or only project, access empty state, or project picker).
- `tests/Feature/Projects/AuthorizationMatrixTest.php`: one `actions` row (same statuses as `competitors`), because that test requires every `{project}` route to be listed.
- `resources/views/layouts/sidebar.blade.php`: an **Action Center** link in the SEO tools group, same target rules as the other tools.

## What exists
| File | Purpose |
|---|---|
| `resources/views/actions/index.blade.php` | Page shell: header, preview panel (state, role), five tabs, toast |
| `.../partials/_overview.blade.php` | Integration notice, six KPI cards, actions-by-status chart, approval queue, workflow strip |
| `.../partials/_list.blade.php` | Action table: status chips, search, risk / type / assignee / priority / created filters, sort, pagination, bulk bar, row menu, Export CSV (not wired) |
| `.../partials/_board.blade.php` | Kanban-style board, one column per status, same filters |
| `.../partials/_activity.blade.php` | Latest status changes of all actions |
| `.../partials/_settings.blade.php` | Approval rules (display only): approval always on, high-risk rules, risk map, limits, audit events |
| `.../partials/_dialogs.blade.php` | Row menu, detail drawer (current vs proposed diff, reason and evidence, timeline, comments, role- and status-aware buttons), decision dialogs, "not available yet" dialog |
| `.../partials/_script.blade.php` | Alpine logic (`actionCenter`), including the browser-side role and status rules |
| `.../mock.php` | **All sample data** (the `$ac` array): 16 actions in all 8 statuses, 4 members, risk map |
| `resources/js/google-explorer.js` | Reused Chart.js wrapper from Module 5 (unchanged) |

## What works in the browser (frontend only)
Tabs; search, filters, sort, pagination; board; detail drawer with word-level diff of current and proposed values, "AI suggestion — review" label, status timeline and comments; **approve** (high-risk actions need a second dialog showing exactly what changes and the typed phrase `CONFIRM`); **bulk approve** limited to low-risk actions that wait for approval; **reject** (reason required); **edit** the proposed value (editing an approved or scheduled action cancels the approval and returns it to pending approval); **schedule** (future date, at most 90 days) and remove schedule; **assign**; **comment**; **mark manual task completed** (note required); **reopen** a rejected action; **retry** a failed one (attempt limit 3); **send for approval**. Preview switches imitate the four project roles (viewer read-only; editor can edit, assign and comment but not approve, reject or schedule; owner and SEO manager can decide) and the "no actions yet" state. The state machine follows `CLAUDE_CODE_IMPLEMENTATION_GUIDE.md` §6.3. All edits live in the browser tab and vanish on reload.

## Data shape (`$ac`)
`meta` (approval_required, max_schedule_days, max_attempts, integration), `project`, label maps (`statuses`, `risks`, `priorities`), `types` (label and fixed risk per action type), `members[]`, `actions[]` (id, title, type, status, priority, risk, page, element, assignee, ai, manual, current, proposed, reason, evidence[], recommendation, created, scheduled_at, error, attempts, max_attempts, edited, high_risk_confirmed_at, history[], comments[]), `audit_events[]`. When the backend exists, the controller passes the same shape as `$ac` and the `$ac ??= require ...` line in `index.blade.php` is deleted, together with the preview panel and the `<x-google.not-wired>` tags.

## Not wired (needs backend)
Every decision (approve, reject, edit, schedule, assign, comment, complete, retry, reopen) is browser-only: no database write, no status history row, no audit event, no notification, no row locking or conflict handling, no server-issued high-risk token, no execution and no stale-approval check. Export CSV is not wired. The risk map, roles and rules shown are the documented ones, enforced only in the browser here; the real module must enforce them on the server.
