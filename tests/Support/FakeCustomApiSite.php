<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Crawler\FakeHttpFetcher;
use App\Services\Execution\Support\RequestSigner;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A simulated website implementing docs/CUSTOM_API.md version 1 (through Http::fake): bearer token, optional HMAC signature with a replay window,
 * resources by URL, PUT with expected_old_value (409 on mismatch), DELETE = unpublish, and redirects. Pages are mirrored into FakeHttpFetcher.
 */
final class FakeCustomApiSite
{
    public const TOKEN = 'tok_0123456789abcdef0123456789abcdef';

    public const SECRET = 'sec_0123456789abcdef0123456789abcdef';

    /** @var array<string, array<string, string>> url => fields */
    public array $resources = [];

    /** @var array<string, string> from url => target */
    public array $redirects = [];

    /** @var list<string> */
    public array $fields = ['title', 'meta_description', 'canonical', 'h1', 'slug', 'content', 'status'];

    public bool $offersRedirects = true;

    public bool $requireSignature = false;

    public int $badSignatures = 0;

    /** @var list<string> */
    public array $writes = [];

    private bool $installed = false;

    public function __construct(public string $domain, private ?FakeHttpFetcher $fetcher = null) {}

    public function base(): string
    {
        return 'https://'.$this->domain.'/seo-expert/v1';
    }

    /** @param array<string, string> $fields */
    public function add(string $url, array $fields = []): self
    {
        $this->resources[$url] = $fields + ['title' => 'Old title', 'meta_description' => '', 'canonical' => '', 'h1' => 'Heading', 'slug' => basename($url), 'content' => '<p>Hello</p>', 'status' => 'published'];
        $this->mirror($url);

        return $this;
    }

    /** Installs the fake once (Http::fake runs every registered stub, so a second install would handle each request twice). */
    public function install(): self
    {
        if (! $this->installed) {
            Http::fake(fn (Request $r) => $this->handle($r));
            $this->installed = true;
        }

        return $this;
    }

    private function mirror(string $url): void
    {
        if ($this->fetcher === null) {
            return;
        }
        $f = $this->resources[$url];
        $this->fetcher->remove($url);
        if (isset($this->redirects[$url])) {
            $this->fetcher->addRedirect($url, $this->redirects[$url]);

            return;
        }
        $this->fetcher->addPage($url, $f['status'] === 'published'
            ? '<html><head><title>'.e($f['title']).'</title><meta name="description" content="'.e($f['meta_description']).'"></head><body><h1>'.e($f['h1']).'</h1>'.$f['content'].'</body></html>'
            : '<html><body>Gone</body></html>', $f['status'] === 'published' ? 200 : 410);
    }

    private function handle(Request $r): mixed
    {
        if (($r->header('Authorization')[0] ?? '') !== 'Bearer '.self::TOKEN) {
            return Http::response(['error' => 'unauthorized'], 401);
        }
        $path = (string) parse_url($r->url(), PHP_URL_PATH);
        $query = (string) parse_url($r->url(), PHP_URL_QUERY);
        if ($this->requireSignature) {
            $ok = RequestSigner::verify(self::SECRET, (string) ($r->header(RequestSigner::TIMESTAMP_HEADER)[0] ?? ''), (string) ($r->header(RequestSigner::SIGNATURE_HEADER)[0] ?? ''),
                $r->method(), $path.($query !== '' ? '?'.$query : ''), $r->body());
            if (! $ok) {
                $this->badSignatures++;

                return Http::response(['error' => 'bad signature'], 401);
            }
        }
        parse_str($query, $q);
        $route = substr($path, strlen('/seo-expert/v1'));
        $data = $r->data();

        if ($route === '/info') {
            return Http::response(['name' => 'Fake shop', 'version' => '1', 'fields' => $this->fields, 'redirects' => $this->offersRedirects]);
        }
        if ($route === '/resource') {
            $url = (string) ($q['url'] ?? $data['url'] ?? '');
            if (! isset($this->resources[$url])) {
                return Http::response(['error' => 'not found'], 404);
            }
            $res = &$this->resources[$url];
            if ($r->method() === 'GET') {
                return Http::response(['id' => md5($url), 'url' => $url, 'fields' => $res]);
            }
            $this->writes[] = $r->method().' '.$route;
            if ($r->method() === 'DELETE') {
                if ($res['status'] !== ($q['expected_old_value'] ?? '')) {
                    return Http::response(['error' => 'conflict', 'current' => $res['status']], 409);
                }
                $res['status'] = 'unpublished';
            } else {
                $field = (string) $data['field'];
                if (($res[$field] ?? null) !== $data['expected_old_value']) {
                    return Http::response(['error' => 'conflict', 'current' => $res[$field] ?? null], 409);
                }
                $res[$field] = (string) $data['value'];
            }
            unset($res);
            $this->mirror($url);

            return Http::response(['ok' => true]);
        }
        if ($route === '/redirects') {
            $from = (string) ($q['from'] ?? $data['from'] ?? '');
            if ($r->method() === 'GET') {
                return isset($this->redirects[$from]) ? Http::response(['from' => $from, 'to' => $this->redirects[$from]]) : Http::response(['error' => 'not found'], 404);
            }
            $this->writes[] = $r->method().' '.$route;
            $expected = $r->method() === 'DELETE' ? ($q['expected_old_value'] ?? '') : $data['expected_old_value'];
            if (($this->redirects[$from] ?? null) !== ($expected === '' ? null : $expected)) {
                return Http::response(['error' => 'conflict'], 409);
            }
            if ($r->method() === 'DELETE') {
                unset($this->redirects[$from]);
            } else {
                $this->redirects[$from] = (string) $data['to'];
            }
            if (isset($this->resources[$from])) {
                $this->mirror($from);
            } elseif ($this->fetcher !== null) {
                $this->fetcher->remove($from);
                if (isset($this->redirects[$from])) {
                    $this->fetcher->addRedirect($from, $this->redirects[$from]);
                }
            }

            return Http::response(['ok' => true], $r->method() === 'POST' ? 201 : 200);
        }

        return Http::response(['error' => 'no route'], 404);
    }
}
