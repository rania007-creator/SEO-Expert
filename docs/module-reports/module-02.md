# Module 2 — Website Verification and Crawler

Date: 2026-12-03 · Branch: `module/02-verification-crawler` · Requirements: FR-06–FR-11, FR-45 (crawl CSV) · Use cases UC-02, UC-03 (crawl part).

## What was built
- **Data (M2.1):** `crawls`, `pages`, `page_links`, `page_images`, `sitemap_entries`; `projects.verified_domain` (unique) and `verification_checked_at`; models and factories.
- **Safety (M2.2/M2.3):** `SsrfGuard` (private/reserved/mapped/NAT64 ranges, numeric hosts, ports, credentials, DNS pinned), `HttpFetcher` contract with a real and a fake implementation; redirects followed manually and checked per hop; body size cap; no cookies or auth headers.
- **Parsing (M2.4–M2.7):** `UrlNormalizer`, `RobotsTxt` (groups, wildcards, crawl-delay), `SitemapReader` (index, gzip, entity-safe, caps), `PageParser` (title, meta, headings, canonical, robots, links, images/alt, schema types, word count, content hash).
- **Crawler (M2.8–M2.10):** `CrawlerService` (breadth-first, depth/page limits, politeness delay, resumable batches, cancel), `LinkGraph` (inbound counts, sitemap flags, orphans), `CrawlStarter`, `RunCrawlJob` (queue `crawl`, unique, 3 tries, safe failure message).
- **Verification (M2.11):** meta tag or file proof, one verified project per domain, monthly `verification:recheck`.
- **UI (M2.12):** verification section in settings, crawl start form, live progress (polling), results table with filters/sort/pagination, page detail, crawl comparison, CSV export.
- **Maintenance (M2.13):** `crawl:scheduled`, `crawl:prune`, `verification:recheck`.
- **Fixture (M2.14):** 22-page fixture site with ground truth (`tests/Fixtures/expected-issues.json`) served in tests by the fake fetcher and by `php -S` for manual QA.

## Defects found by testing and fixed
| # | Defect | Fix |
|---|---|---|
| 1 | Real fetcher reported every request as `connection_failed` (wrong PSR response accessor) | `toPsrResponse()`; unexpected exceptions are now reported to the log |
| 2 | Orphan detection used `UPDATE ... WHERE EXISTS (subquery on same table)` (MySQL error 1093) | LEFT JOIN update |
| 3 | Cancel check compared an enum to a string, so a cancelled crawl never stopped | Compare both forms |
| 4 | Test run with leaked environment variables wiped the dev database | `tools/test.ps1` clears them; dev DB was reseeded |

## Test results
- Suite: **696 passed / 696**, 2026 assertions. `composer check`: Pint clean, PHPStan level 5 clean.
- New in this module (~400): unit tests for the URL normalizer, robots.txt, SSRF guard, page parser, sitemap reader; feature tests for the fetcher, crawler service, link graph, verification, HTTP/job/commands, the authorization matrix (56 route x actor cases) and the fixture crawl against ground truth.
- Manual QA (M2.Q): real fetcher against the fixture server (`php -S 127.0.0.1:8081`), 28 pages crawled / 29 rows / 4 errors / orphan `/orphan.html` — identical to the ground truth.

## Deviations
- `StartCrawlJob` merged into `CrawlStarter` (see DECISIONS.md).
- The opt-in live-fixture PHPUnit group was not added; the same check was run manually (above).
- Dev database was wiped once by a test run before `tools/test.ps1` existed; it was reseeded with the demo data.
