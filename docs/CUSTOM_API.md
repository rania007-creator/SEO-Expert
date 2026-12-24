# SEO Expert custom website API — version 1

For websites that are not WordPress. The website implements these endpoints; SEO Expert calls them to apply **approved** changes. Nothing is ever sent without an approval in the Action Center.

## Basics
- **Base address:** chosen by you, on the project's verified domain, over https, for example `https://example.com/seo-expert/v1`. Enter it on the project's Website page.
- **Authentication:** every request carries `Authorization: Bearer <token>`. The token is at least 32 characters long and is stored encrypted by SEO Expert.
- **Optional signature:** when you also set a signing secret, every request carries `X-SEO-Expert-Timestamp` (Unix seconds) and `X-SEO-Expert-Signature` = hex HMAC-SHA256 with the secret over
  `<timestamp>\n<METHOD>\n<path with query string>\n<sha256 hex of the raw body ("" for GET/DELETE)>`.
  Reject a request whose timestamp is more than 300 seconds away from your clock (replay protection).
- **JSON** in and out. SEO Expert never follows redirects: the base address must answer directly.
- **Old-value check:** every write carries `expected_old_value`. If the field no longer has that value, answer **409** and change nothing. This is what keeps a change made on your site in the meantime from being overwritten.

## Endpoints
| Method and path | Purpose | Answer |
|---|---|---|
| `GET /info` | Connection test | `{"name": "My shop", "version": "1", "fields": ["title", "meta_description", "canonical", "h1", "slug", "content", "status"], "redirects": true}` (list only what you support) |
| `GET /resource?url=<page url>` | Read a page | `{"id": "123", "url": "...", "fields": {"title": "...", "meta_description": "...", "canonical": "...", "h1": "...", "slug": "...", "content": "<p>...</p>", "status": "published"}}`, 404 if unknown |
| `PUT /resource` | Change one field | body `{"url": "...", "field": "title", "value": "New", "expected_old_value": "Old"}` → 200, or 409 on mismatch |
| `DELETE /resource?url=<page url>&expected_old_value=published` | **Unpublish** a page (page delete is never permanent) | 200, or 409. Restoring uses `PUT` with `field` = `status`, `value` = `published` |
| `GET /redirects?from=<old url>` | Read a redirect | `{"from": "...", "to": "/new"}` or 404 |
| `POST /redirects` | Create a redirect | body `{"from": "...", "to": "/new", "status": 301, "expected_old_value": null}` → 201, or 409 |
| `DELETE /redirects?from=<old url>&expected_old_value=/new` | Remove a redirect (rollback) | 200, or 409 |

Fields: `title` (the `<title>`), `meta_description`, `canonical`, `h1`, `slug` (last part of the address), `content` (the page body HTML; image alt text and internal links are edited inside it by SEO Expert), `status` (`published` / `unpublished`).

Status codes SEO Expert understands: 401 (wrong token or signature), 403 (not allowed), 404, 409 (old value differs), 422 (invalid value), 429 (slow down), 5xx (temporary error).

## What SEO Expert does with it
1. Reads the page (`GET /resource`) and works out the exact change. Temporary errors here are retried a few times: nothing has been written yet.
2. Stores the current value in its change log **before** writing.
3. If the page already has the new value, it writes nothing.
4. Sends one `PUT` (or `POST /redirects`, or `DELETE` for unpublish) with `expected_old_value`. A write is **never repeated automatically**.
5. Reads the value back, then checks the live page.
6. A rollback writes the stored previous value back with `expected_old_value` = the value it wrote.

## Reference implementation (Laravel, for your own site)
```php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::prefix('seo-expert/v1')->middleware('seo-expert.auth')->group(function () {
    Route::get('/info', fn () => ['name' => config('app.name'), 'version' => '1', 'fields' => ['title', 'meta_description', 'h1', 'status'], 'redirects' => false]);

    Route::get('/resource', function (Request $r) {
        $page = Page::where('url', $r->query('url'))->firstOrFail();
        return ['id' => (string) $page->id, 'url' => $page->url, 'fields' => $page->only('title', 'meta_description', 'h1', 'status')];
    });

    Route::put('/resource', function (Request $r) {
        $data = $r->validate(['url' => 'required', 'field' => 'required|in:title,meta_description,h1,status', 'value' => 'nullable|string', 'expected_old_value' => 'nullable|string']);
        return DB::transaction(function () use ($data) {
            $page = Page::where('url', $data['url'])->lockForUpdate()->firstOrFail();
            if ((string) $page->{$data['field']} !== (string) $data['expected_old_value']) {
                return response()->json(['error' => 'conflict', 'current' => $page->{$data['field']}], 409);
            }
            $page->update([$data['field'] => $data['value']]);
            return ['ok' => true];
        });
    });
});

// Middleware "seo-expert.auth": bearer token, then the optional signature.
$token = $request->bearerToken();
abort_unless(is_string($token) && hash_equals(config('services.seo_expert.token'), $token), 401);
if ($secret = config('services.seo_expert.secret')) {
    $ts = (string) $request->header('X-SEO-Expert-Timestamp');
    $path = $request->getPathInfo().($request->getQueryString() ? '?'.$request->getQueryString() : '');
    $expected = hash_hmac('sha256', $ts."\n".$request->method()."\n".$path."\n".hash('sha256', $request->getContent()), $secret);
    abort_unless(ctype_digit($ts) && abs(time() - (int) $ts) <= 300 && hash_equals($expected, (string) $request->header('X-SEO-Expert-Signature')), 401);
}
```
