# Module 8 — static frontend (AI Recommendation and Content Assistant)

**Status (2026-12-18): connected to the backend.** The screens below now read real data (`AiExplorer`) and save every action on the server; the backend, the LLM layer and the tests are described in `docs/module-reports/module-08.md`. The sample data (`mock.php`) and the preview panel were removed. The routing, controller and test notes in this file describe the original static build and are kept for the data shape; the controller is now `RecommendationsController`.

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
| `.../mock.php` | Deleted 2026-12-18 (was the sample data). The `$ai` array now comes from `App\Services\Ai\AiExplorer`; extra keys: `meta.run`, `meta.running`, `meta.can_manage`, `meta.can_edit`, `meta.limit` (daily), `history`, `usage.failed_30d` |
| `resources/js/google-explorer.js` | Reused Chart.js wrapper from Module 5 (unchanged) |

## What works in the browser (frontend only)
Tabs; recommendation search, filters, sorting, pagination, detail drawer, accept / mark done / dismiss / reopen, copy as text; content assistant with validation (keyword 3–80 characters, optional path or URL) that builds a **template-based sample brief** in the browser (title and meta length counters, outline, FAQ, internal links, quality checks, copy); link idea decisions and copy of the link HTML; per-keyword final intent choice; usage meter that counts the sample briefs you generate. Preview switches imitate states the backend will report: nothing generated, AI switched off, monthly limit reached, and the four project roles (viewers are read-only; editors can generate but not decide). All edits live in the browser tab and vanish on reload.

## Data shape (`$ai`)
`meta` (limit, used, provider, resets), `project`, label maps (`categories`, `sources`, `priorities`, `levels`, `statuses`, `intent_labels`), `recommendations[]` (id, title, category, priority, impact, effort, confidence, status, source, url, problem, why, steps[], evidence[], ai, created), `links[]`, `intents[]`, `assistant` (options and link pool), `usage`. When the backend exists, the controller passes the same shape as `$ai` and the `$ai ??= require ...` line in `index.blade.php` is deleted, together with the preview panel and the `<x-google.not-wired>` tags.

## Not wired (needs backend)
Generate recommendations, Export CSV, Save brief, Send to Action Center (Module 9), Add link to page (Module 10). The assistant's output is a fixed template, not AI. The confidence, relevance and priority figures, evidence lines and every recommendation are made-up examples; real prompt building, response validation, template fallback, intent labelling and usage accounting are not implemented.

## Additions of 2026-12-19 (data shape and UI)
- `recommendations[]` rows also carry: `advice` (the editable advice text), `edited`, `edited_at`, `original` (`{recommendation, steps}` kept at the first edit), `evidence_items` (`[{text, href|null}]`, `href` only for a real stored record), `sources` (`[{label, href}]`) and `action` (`{id, status, href}` or null; the link opens the Action Center drawer through `?open=`).
- `assistant.modes` = `brief | article_ideas | expansion | refresh`. A non-brief result is `{id, status, mode, mode_label, source: 'template', keyword, url, items: [{title, text, why, ref}], based_on, insufficient, message}`; `items[].title` and `.text` are editable (PATCH `content/{id}` with `items`).
- New endpoints: `PATCH recommendations/{id}/advice` (`{recommendation, steps}` or `{restore: true}`), `POST recommendations/from-source` (`{kind, id}`), `POST recommendations/content` with `mode`. Keywords and Competitors pages call `from-source` from their "Create recommendation" buttons.
