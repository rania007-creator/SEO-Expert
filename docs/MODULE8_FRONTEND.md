# Module 8 — static frontend (AI Recommendation and Content Assistant)

**Status: frontend only, sample data, not connected.** No model, migration, `LlmClient`, prompt builder, validator, job, content assistant service, linking engine or intent classifier exists for Module 8, and no AI provider is ever contacted. The only backend additions are the routing and view-rendering pieces needed to open the screens:

- `routes/web.php`: `GET /projects/{project}/recommendations` (`recommendations.index`), inside the existing project-scoped group (`project.member`, `project.current`) with `project.verified` (same as Google Data, Keywords and Competitors), and `GET /recommendations` (`recommendations.overview`) for the project-less sidebar entry.
- `app/Http/Controllers/Recommendations/RecommendationsPreviewController.php`: `authorize('view', $project)` and renders the view. No queries, no logic.
- `app/Http/Controllers/Integrations/ProjectEntryController.php`: one added `recommendations()` method that calls the existing `enter()` (redirect to the current or only project, access empty state, or project picker).
- `tests/Feature/Projects/AuthorizationMatrixTest.php`: one `recommendations` row (same statuses as `competitors`), because that test requires every `{project}` route to be listed.
- `resources/views/layouts/sidebar.blade.php`: an **AI Assistant** link, same target rules as Google Data, Keywords and Competitors.

## What exists
| File | Purpose |
|---|---|
| `resources/views/recommendations/index.blade.php` | Page shell: header, preview panel (state, role, limit switch), six tabs, AI-off and limit banners, toast |
| `.../partials/_overview.blade.php` | Six KPI cards, two charts (by category, by priority), quick wins, source breakdown, empty state |
| `.../partials/_recommendations.blade.php` | Recommendation table: search, category / priority / source / status filters, sort, pagination, row menu, Generate and Export CSV (not wired) |
| `.../partials/_assistant.blade.php` | Content brief form (keyword, page, type, tone, length) with validation, sample result, copy, session history |
| `.../partials/_links.blade.php` | Internal-link ideas: from page, to page, anchor, relevance, accept / dismiss / reopen |
| `.../partials/_intent.blade.php` | Rule-based vs AI search-intent label, confidence, final intent picker |
| `.../partials/_usage.blade.php` | Monthly usage meter, per-feature usage, weekly chart, provider card, what is sent to the AI (planned) |
| `.../partials/_dialogs.blade.php` | Row action menu, recommendation detail drawer, "not available yet" dialog |
| `.../partials/_script.blade.php` | Alpine logic (`aiModule`) |
| `.../mock.php` | **All sample data** (the `$ai` array): 12 recommendations, 10 link ideas, 10 intent labels, usage figures, assistant options |
| `resources/js/google-explorer.js` | Reused Chart.js wrapper from Module 5 (unchanged) |

## What works in the browser (frontend only)
Tabs; recommendation search, filters, sorting, pagination, detail drawer, accept / mark done / dismiss / reopen, copy as text; content assistant with validation (keyword 3–80 characters, optional path or URL) that builds a **template-based sample brief** in the browser (title and meta length counters, outline, FAQ, internal links, quality checks, copy); link idea decisions and copy of the link HTML; per-keyword final intent choice; usage meter that counts the sample briefs you generate. Preview switches imitate states the backend will report: nothing generated, AI switched off, monthly limit reached, and the four project roles (viewers are read-only; editors can generate but not decide). All edits live in the browser tab and vanish on reload.

## Data shape (`$ai`)
`meta` (limit, used, provider, resets), `project`, label maps (`categories`, `sources`, `priorities`, `levels`, `statuses`, `intent_labels`), `recommendations[]` (id, title, category, priority, impact, effort, confidence, status, source, url, problem, why, steps[], evidence[], ai, created), `links[]`, `intents[]`, `assistant` (options and link pool), `usage`. When the backend exists, the controller passes the same shape as `$ai` and the `$ai ??= require ...` line in `index.blade.php` is deleted, together with the preview panel and the `<x-google.not-wired>` tags.

## Not wired (needs backend)
Generate recommendations, Export CSV, Save brief, Send to Action Center (Module 9), Add link to page (Module 10). The assistant's output is a fixed template, not AI. The confidence, relevance and priority figures, evidence lines and every recommendation are made-up examples; real prompt building, response validation, template fallback, intent labelling and usage accounting are not implemented.
