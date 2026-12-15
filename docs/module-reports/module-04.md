# Module 4 — On-Page SEO and Content Analysis

Date: 2026-12-08 · Branch: `module/04-onpage-content` · Requirements: FR-13, FR-14, FR-15, FR-16 (page level), FR-17 (on-page + content parts), FR-18, FR-45 (on-page export) · UC-03, partial UC-11.

## What was built
- **Data (M4.1):** migration `2026_04_01_000001_create_onpage_columns` — `pages.seo_score`, `shingle_signature`, `readability`, `target_keyword`, `intro_text`. Project keywords in `projects.settings.target_keywords`, page keywords in `settings.page_keywords`.
- **Rules (M4.2/M4.3):** 22 rules (title, meta, H1, heading skip, image alt/dimensions, schema, viewport, internal links, target keyword in title/H1, thin, duplicate, near-duplicate, readability), registered by config only.
- **Intent (M4.4):** rule-based `IntentClassifier`, null when unclear; 64 table phrases tested.
- **PageAnalyzer (M4.5):** 21-check checklist, page `seo_score`, computed inside every audit run.
- **Score integration (M4.6):** on-page and content scores now exist; overall uses four groups; Authority still "not available". Score distribution stored per crawl and shown on the overview.
- **Recommendations (M4.7):** `fallback()` for all 43 rules, shown as "Suggested fix".
- **UI (M4.8):** On-Page tab (summary, distribution, filters, sort, pagination), page SEO checklist (keyword form, content depth chart, outline, partner pages, issues, images), target keywords panel in Audit Settings, SEO score card on the crawl page details.
- **Export/events (M4.9):** CSV export of the table; events `page.target_keyword_set`, `audit.keywords_updated`.

## Integration with earlier modules
Crawler stores the new facts; audit runner, calculator, issue lifecycle, exports, settings (thresholds incl. title/meta/thin), page details and the tabs all reuse Module 2/3 structure. Shared `App\Support\Csv` now serves both CSV exports.

## Decisions and fixture change
See `docs/DECISIONS.md` (2026-12-08). The fixture's planted `images_without_alt` now counts 1 (second image is decorative).

## Test results
At completion (2026-12-08): **1166 passed**, 4547 assertions (Module 3 ended at 962). Pint clean, PHPStan clean, `npm run build` OK. New: rule boundary tests (29/30/60/61, 69/70/160/161), MinHash, text metrics (Urdu/Arabic/CJK), intent table, analyzer, parser, ground truth TC-09/TC-10 for on-page, UI, XSS, N+1, export, authorization matrix.

## Re-verification (2026-12-15)
Run against `seo_expert_test` only (the development database was not touched):
- Module 4 suites (`tests/Feature/OnPage`, `tests/Unit/OnPage`, `tests/Unit/Content`, `AuditGroundTruthTest`): **211 passed**, 1048 assertions, 0 failed, 0 skipped.
- Full suite: **1435 passed**, 6499 assertions, 0 failed, 0 skipped (the count includes the later Module 5-12 frontend tests).
- Two problems found and fixed outside Module 4 code: a stale `public/build` Vite manifest (45 failures; fixed by `npm run build`, no source change) and `ProjectManagementTest::test_create_project_button_stays_visible_on_dashboard_and_projects_at_the_plan_limit`, which never seeded the free plan (fixed in the test by seeding `PlanSeeder`).
- The PDF export of the On-Page table (`OnPagePdfExportController`, added with the Module 3 PDF change) is covered by the authorization matrix only; its content is not tested.

## Open points
- Manual browser QA (M4.Q) has not been done; the views are covered by feature tests only.
- M4.G: merged to main (`b176fec`), but `composer check` has not been re-run for the tag and the `module-04-complete` tag does not exist yet. The tag is left to the project owner.
