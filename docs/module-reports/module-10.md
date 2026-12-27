# Module 10 — Website Execution (WordPress and custom website API)

Date: 2026-12-19 · Branch `module/10-website-execution` (from `main`; built from scratch, local only, not pushed) · guide §M10.1–M10.9.

## Status in one paragraph
Approved actions from the Action Center can now be applied to the project's real website through the WordPress REST API or a documented custom website API. Module 10 plugs into the executor slot (`ExecutionContract`) that Module 9 already provides, so Module 9's job still owns the whole lifecycle: the approval and value-hash check, the lock that runs an action once, the stale check, live-page verification and every status change. Module 10 only applies the change. Before each write it stores the previous value, then writes with an old-value check, reads the value back and records everything in a change log. A completed change can be rolled back. **Everything is tested against simulated websites (`Http::fake`) only; no live WordPress site or custom API was used.**

## Workflow
1. **Connect (owner):** Website → Connection. Choose WordPress (user name + Application Password) or the custom API (token, optional signing secret). The address must be https on the verified domain. The details are tested first and stored (encrypted, in the existing `integrations` table) only if the test passes. One website connection per project.
2. **Approve (Module 9, unchanged):** in the Action Center, an SEO manager or owner approves (high risk: with the typed second confirmation). "Approve & run" queues Module 9's `ExecuteActionJob`. Scheduled actions are run by Module 9's `actions:dispatch-due`.
3. **Module 9 job:** checks the website is verified and the approval matches the value, then claims the action (`executing`, locked). It stores the page value as seen by the crawler and stops if the page changed since approval.
4. **Module 10 executor (`WebsiteExecutor::execute`):**
   1. Refuses a high-risk action without a recorded confirmation.
   2. Waits for a write slot (30 writes per project and minute).
   3. **Preflight, read only:** finds the page and works out the exact before/after. Temporary errors are retried here: 500 ms, then 2 s.
   4. **Stores the previous value** in `website_change_logs`.
   5. If the website already holds the value, writes nothing.
   6. Otherwise makes **one** compare-and-set write. It is never repeated automatically; if the answer is lost, the outcome is logged as "unknown".
   7. Reads the value back.
5. **Module 9 job:** checks the live page (verified / failed / inconclusive), then marks the action Completed or Failed with the reason, and notifies.
6. **Review:** Website → Website changes lists approved and applied actions. Each one shows:
   - a **Preview on website** button (editor and up): the exact change, nothing written;
   - the before/after log of every write and rollback, with request lines (no secrets);
   - the runs.
7. **Rollback (SEO manager and up):** puts back the stored previous value with an old-value check and reads it back. It refuses if the page was edited after the change; the owner can force it. It is audited (`action.rolled_back` / `action.rollback_failed`) and sets `rolled_back_at`. The action stays Completed.

## What can be applied
| Change | WordPress | Custom API |
|---|---|---|
| Meta title, meta description, canonical | Yoast SEO or Rank Math, through the helper plugin `docs/wordpress/seo-expert-helper.php` (old-value check on the server) | fields `title`, `meta_description`, `canonical` |
| H1 | the single H1 in the body; if the body has none, the post title (only when it is the H1 seen at approval) | field `h1` |
| Image alt text, internal link | edited in the body: one image without alt; the first plain-text occurrence of the anchor (never inside links, headings, code, scripts or shortcodes) | same, on the `content` field |
| Slug | `slug` | field `slug` |
| Page delete | moved to the **trash** only | **unpublish** only |
| Redirect | not supported (no WordPress API) | `/redirects` |
| Full content rewrite | not supported | field `content` |
| Manual task | never | never |

Anything unsupported stays approved and waits, with the reason shown on the Website pages. Ambiguous cases (two H1s, two images without alt, two matching pages, the home page on WordPress) are refused rather than guessed.

## Security
- **Roles:** the connection is owner only. The password and token are encrypted, never shown again, never logged, audited or written to runs (tested).
- **Requests:** only to the verified domain (or `www.`) over https, through the crawler's `SsrfGuard` with the IP pinned. No redirects are followed, TLS is verified and timeouts apply.
- **Signing:** optional HMAC-SHA256 signature with a 5-minute replay window for the custom API.
- **Rate limits:** 10/min on connect and test, 30/min on preview and rollback, 30 writes/min per project.
- **Routes:** every route has `auth`, `verified`, `project.member` and `project.verified`, and appears in the authorization matrix.

## Database change
One new migration, `2026_11_01_000001_create_website_change_logs_table`, creates one new table, `website_change_logs`. No existing table or column is changed. Website logins reuse the existing `integrations` table, whose provider list already had `wordpress` and `custom_api`. Rollback reuses Module 9's `action_runs.kind = rollback` and `actions.rolled_back_at`.

## Files
**New:**
- `app/Providers/WebsiteExecutionServiceProvider.php`
- `config/website_execution.php`
- `routes/website.php`
- the migration and `app/Models/WebsiteChangeLog.php`
- `app/Services/Execution/`:
  - `Contracts/SiteAdapter.php`, `Contracts/KnowsConnection.php`
  - `Adapters/AbstractSiteAdapter.php`, `Adapters/WordPressAdapter.php`, `Adapters/CustomApiAdapter.php`
  - `Support/SiteHttp.php`, `Support/ContentEditor.php`, `Support/RequestSigner.php`
  - `AdapterFactory.php`, `WebsiteConnections.php`, `WebsiteExecutor.php`, `RollbackService.php`
  - `PlannedChange.php`, `ConnectionResult.php`, `SiteException.php`
- `app/Jobs/Execution/RollbackWebsiteChangeJob.php`
- `app/Http/Controllers/Execution/WebsiteConnectionController.php`, `WebsiteChangesController.php`
- `resources/views/website/` (`index`, `changes`, `show`, `_tabs`)
- `docs/CUSTOM_API.md`, `docs/wordpress/seo-expert-helper.php`, this report
- tests (below)

**Shared files (approved additions only):**
- `bootstrap/providers.php` (+1 line: registers the provider)
- `tests/Feature/Projects/AuthorizationMatrixTest.php` (+2 lines: Module 10 routes)
- `app/Services/Actions/ActionExplorer.php` (1 line: the "integration connected" banner follows the project's real connection)
- `resources/views/layouts/sidebar.blade.php` (+3 lines: the "Website" item and its section)
- `app/Services/Actions/ActionStaleness.php` (+5 lines: a page that already shows the approved value is not stale)

## Tests
67 new tests in 6 files:
- **`Unit/Execution/ContentEditorTest` (12):** link, image alt and H1 edits; skipped zones; Unicode and entities; refusals; size guard.
- **`Feature/Execution/WebsiteExecutorTest` (20), through Module 9's unchanged job:**
  - TC-15 apply, verify and log; previous value stored before the write; TC-16 bad credentials; TC-26 second and parallel dispatch write once; TC-17 rollback.
  - Rollback refuses a later edit unless forced; retry before the write; a timed-out write is never repeated.
  - An ignored write fails; a stale page is not written; a change made between read and write is not overwritten; already applied → nothing written.
  - High risk needs its confirmation; delete goes to the trash and is restored; rate limit.
  - Module 9 unchanged without a website; banner per project; unsupported type waits; preview writes nothing; no credentials in logs, runs, history or audit; viewer cannot roll back.
- **`WordPressAdapterTest` (12):** plugin, helper and permission detection; failure messages; `rest_route` fallback; URL resolution (found, missing, ambiguous, home); helper old-value check; body edits; title-as-H1 rule; slug; trash and restore; unsupported types; HTTP error mapping; domain and https guard.
- **`CustomApiAdapterTest` (8):** `/info`; signed requests; replay window; old-value conflict; unsupported fields; a redirect created, verified on the live page and rolled back; unpublish and restore; link through `content`.
- **`RetryAfterLostAnswerTest` (3):** a page that already shows the approved value is not stale; every other stale answer is unchanged; a custom-API retry after a lost answer completes without a second write.
- **`WebsiteHttpTest` (12):** roles per page and action; outsiders, Super Admin, guests and unverified projects; cross-project ids; connect with encryption and no secret shown; address and input validation; a failed test stores nothing; preview roles; approve & run from the Action Center; rollback roles and force; sidebar link; reason shown while waiting.

**Result: full suite 1875 passed, 0 failed (9,145 assertions) = the original 1808 Module 1–9 tests (all still passing) + 67 new.** PHPStan (Larastan) clean; Pint clean on all new files; `npm run build` ok.

## Known limitations and open points
- **Manual QA not done:** no live WordPress site or custom API was used. The WordPress adapter follows the public REST API documentation. The helper plugin has not been run on a real WordPress.
- **Retry after a lost answer (fixed):** if the website applied a change but its answer was lost (timeout), the action fails with "outcome unknown". On a manager retry, Module 9's stale check now treats a page that already shows the approved value as not stale (one condition added to `ActionStaleness`, approved by the owner). The executor finds the value already there and writes nothing, and the action completes. Regression tests: `RetryAfterLostAnswerTest` and `WebsiteExecutorTest`.
- **Retries:** automatic retry happens only in the read-only preflight inside one run. Module 9's job runs once (`tries = 1`), and its own retry stays a manager decision.
- **Not supported:** All in One SEO meta fields, redirects on WordPress, the WordPress home page, and full content rewrites on WordPress. These stay manual, with the reason shown.
- **Docs:** `PROGRESS.md`, `README.md` and `docs/TRACEABILITY.md` updated on 2026-12-27 after re-verification (below). `docs/DECISIONS.md` unchanged.

## Re-verification on `main` (2026-12-27, Modules 10 and 11 merged)
Full suite through `tools/test.ps1`: **1937 passed, 0 failed (9,481 assertions)**. Pint passes, PHPStan (Larastan) reports no errors, `npm run build` succeeds. M10.Q (live-site manual QA) and the release tag are still open.

**Manual QA (2026-12-27):** reported as done by the project owner; M10.Q ticked on that basis. The results were not recorded in this report, and I did not run the browser checks myself.
