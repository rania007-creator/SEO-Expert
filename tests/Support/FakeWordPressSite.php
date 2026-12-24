<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Crawler\FakeHttpFetcher;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A simulated WordPress website (REST API through Http::fake). It keeps pages and posts in memory, checks the Application Password, answers like
 * WordPress (including the SEO Expert helper plugin's `seo_expert` field with its server-side old-value check) and mirrors every page into the
 * crawler's FakeHttpFetcher, so Module 9's stale check and live-page verification see what the "website" shows.
 */
final class FakeWordPressSite
{
    public const USER = 'seo-editor';

    public const PASSWORD = 'abcd efgh ijkl mnop qrst uvwx';

    /** @var array<int, array{type: string, slug: string, link: string, status: string, title: string, content: string, seo: array<string, string>}> */
    public array $items = [];

    public string $plugin = 'yoast';

    public bool $helper = true;

    /** @var array<string, bool> */
    public array $caps = ['edit_pages' => true, 'edit_posts' => true, 'delete_pages' => true, 'delete_posts' => true];

    /** Answer every request with this status (simulates outages and blocks). */
    public ?int $failWith = null;

    /** Number of requests that fail with `failWith` before the site recovers (null = all). */
    public ?int $failTimes = null;

    /** Accept writes with 200 but do not store them (a plugin or cache that blocks the change). */
    public bool $ignoreWrites = false;

    /** Permalinks switched off: /wp-json/ answers 404, only /?rest_route= works. */
    public bool $plainPermalinks = false;

    /** Store the write, then let the answer time out (the outcome is unknown to the caller). */
    public bool $timeoutAfterWrite = false;

    /** Called before every write; lets a test change the page "in the meantime". */
    public ?Closure $beforeWrite = null;

    /** @var list<string> "METHOD path" of every write request */
    public array $writes = [];

    public int $requests = 0;

    private bool $installed = false;

    public function __construct(public string $domain, private ?FakeHttpFetcher $fetcher = null) {}

    public function add(int $id, string $path, array $attrs = [], string $type = 'pages'): self
    {
        $this->items[$id] = $attrs + [
            'type' => $type, 'slug' => basename(trim($path, '/')), 'link' => 'https://'.$this->domain.'/'.trim($path, '/').'/', 'status' => 'publish',
            'title' => 'Page '.$id, 'content' => '<p>Hello</p>', 'seo' => ['title' => '', 'description' => '', 'canonical' => ''],
        ];
        $this->mirror($id);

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

    /** The HTML a visitor (and the crawler) sees for a page. */
    public function html(int $id): string
    {
        $p = $this->items[$id];
        $title = $p['seo']['title'] !== '' ? $p['seo']['title'] : $p['title'];
        $h1 = preg_match('~<h1\b~i', $p['content']) ? '' : '<h1>'.e($p['title']).'</h1>';

        return '<html><head><title>'.e($title).'</title>'.($p['seo']['description'] !== '' ? '<meta name="description" content="'.e($p['seo']['description']).'">' : '')
            .($p['seo']['canonical'] !== '' ? '<link rel="canonical" href="'.e($p['seo']['canonical']).'">' : '').'</head><body>'.$h1.$p['content'].'</body></html>';
    }

    private function mirror(int $id): void
    {
        if ($this->fetcher === null) {
            return;
        }
        $p = $this->items[$id];
        $this->fetcher->remove($p['link']);
        $this->fetcher->remove(rtrim($p['link'], '/'));
        if ($p['status'] === 'publish') {
            $this->fetcher->addPage($p['link'], $this->html($id));
            $this->fetcher->addPage(rtrim($p['link'], '/'), $this->html($id));
        } else {
            $this->fetcher->addPage($p['link'], '<html><body>Not found</body></html>', 404);
            $this->fetcher->addPage(rtrim($p['link'], '/'), '<html><body>Not found</body></html>', 404);
        }
    }

    private function handle(Request $r): mixed
    {
        $this->requests++;
        $url = parse_url($r->url());
        if (! in_array($url['host'] ?? '', [$this->domain, 'www.'.$this->domain], true)) {
            return Http::response(['message' => 'wrong host'], 421);
        }
        if ($this->failWith !== null && ($this->failTimes === null || $this->failTimes-- > 0)) {
            return $this->failWith === 200 ? Http::response('<html>Blocked by a firewall</html>', 200) : Http::response(['message' => 'failure'], $this->failWith);
        }
        $route = (string) ($url['path'] ?? '/');
        parse_str((string) ($url['query'] ?? ''), $query);
        if ($this->plainPermalinks && str_starts_with($route, '/wp-json')) {
            return Http::response('<html>Not found</html>', 404);
        }
        if (isset($query['rest_route'])) {
            $route = '/wp-json'.$query['rest_route'];
        }
        if ($route === '/wp-json/' || $route === '/wp-json') {
            $ns = ['oembed/1.0', 'wp/v2', $this->plugin === 'yoast' ? 'yoast/v1' : ($this->plugin === 'rankmath' ? 'rankmath/v1' : 'aioseo/v1')];
            if ($this->helper) {
                $ns[] = 'seo-expert/v1';
            }

            return Http::response(['name' => 'Fake WordPress', 'namespaces' => $ns]);
        }
        if (($r->header('Authorization')[0] ?? '') !== 'Basic '.base64_encode(self::USER.':'.str_replace(' ', '', self::PASSWORD))) {
            return Http::response(['code' => 'rest_not_logged_in', 'message' => 'You are not currently logged in.'], 401);
        }
        if ($route === '/wp-json/wp/v2/users/me') {
            return Http::response(['id' => 7, 'name' => 'SEO Editor', 'capabilities' => $this->caps]);
        }
        if (preg_match('~^/wp-json/wp/v2/(pages|posts)$~', $route, $m)) {
            $ids = array_keys(array_filter($this->items, fn ($p) => $p['type'] === $m[1] && $p['slug'] === ($query['slug'] ?? '') && $p['status'] !== 'trash'));

            return Http::response(array_map(fn ($id) => $this->json($id), $ids));
        }
        if (preg_match('~^/wp-json/wp/v2/(pages|posts)/(\d+)$~', $route, $m) && isset($this->items[(int) $m[2]]) && $this->items[(int) $m[2]]['type'] === $m[1]) {
            $id = (int) $m[2];
            if ($r->method() === 'GET') {
                return Http::response($this->json($id));
            }

            return $this->write($id, $r);
        }

        return Http::response(['code' => 'rest_no_route', 'message' => 'No route was found.'], 404);
    }

    private function write(int $id, Request $r): mixed
    {
        $this->writes[] = $r->method().' '.parse_url($r->url(), PHP_URL_PATH);
        if ($this->beforeWrite !== null) {
            ($this->beforeWrite)($this, $id);
        }
        $p = &$this->items[$id];
        $data = $r->data();
        if (isset($data['seo_expert'])) {
            $f = (string) $data['seo_expert']['field'];
            if (($p['seo'][$f] ?? '') !== (string) $data['seo_expert']['expected']) {
                return Http::response(['code' => 'seo_expert_conflict', 'message' => 'The value changed.'], 409);
            }
        }
        if (! $this->ignoreWrites) {
            if ($r->method() === 'DELETE') {
                $p['status'] = 'trash';
            } else {
                foreach (['content', 'title', 'slug', 'status'] as $k) {
                    if (array_key_exists($k, $data)) {
                        $p[$k] = (string) $data[$k];
                        if ($k === 'slug') {
                            $p['link'] = preg_replace('~[^/]+/$~', $p['slug'].'/', $p['link']);
                        }
                    }
                }
                if (isset($data['seo_expert'])) {
                    $p['seo'][(string) $data['seo_expert']['field']] = (string) $data['seo_expert']['value'];
                }
            }
        }
        unset($p);
        $this->mirror($id);
        if ($this->timeoutAfterWrite) {
            $this->timeoutAfterWrite = false;
            throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds');
        }

        return Http::response($this->json($id));
    }

    /** @return array<string, mixed> */
    private function json(int $id): array
    {
        $p = $this->items[$id];
        $out = ['id' => $id, 'link' => $p['link'], 'slug' => $p['slug'], 'status' => $p['status'], 'title' => ['raw' => $p['title'], 'rendered' => e($p['title'])],
            'content' => ['raw' => $p['content'], 'rendered' => $p['content']]];
        if ($this->helper) {
            $out['seo_expert'] = ['plugin' => $this->plugin] + $p['seo'];
        }

        return $out;
    }
}
