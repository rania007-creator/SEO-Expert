# API

No JSON API yet. Chart/progress endpoints are documented here as modules add them.

## Crawl progress (Module 2)
`GET /projects/{project}/crawls/{crawl}/progress` (any project member, session auth, `Cache-Control: no-store`)
```json
{"status":"running","label":"Running","finished":false,"progress":35,"pages_crawled":7,"pages_found":20,"queue_size":13,"errors":0,"elapsed_seconds":42,"error_message":null}
```
`GET /projects/{project}/crawls/{crawl}/export` streams the pages as CSV (UTF-8 with BOM; cells starting with `= + - @` are prefixed with `'`).
