<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Contracts\HttpFetcher;
use App\Models\KeyPageCheck;
use App\Models\Project;
use App\Services\Crawler\FetchOptions;
use App\Services\Crawler\PageParser;
use App\Support\Clock;
use App\Support\Sleeper;
use Illuminate\Support\Facades\DB;

/**
 * Daily health check of the key pages between full crawls (guide M11.5): the home page and the top `monitoring.key_pages` pages by Search
 * Console clicks of the last 28 days, only on the project's own domain, verified projects only. Polite (one request at a time with
 * `key_page_delay_ms` between them, redirects not followed, the crawler's SSRF guard). It records the state; the alert rules decide.
 */
class KeyPageMonitor
{
    public function __construct(private HttpFetcher $http, private PageParser $parser, private Sleeper $sleeper) {}

    /** @return array{checked: int, problems: int} */
    public function check(Project $project): array
    {
        if (! $project->isVerified()) {
            return ['checked' => 0, 'problems' => 0];
        }
        $pages = $this->keyPages($project);
        $now = Clock::now();
        $problems = 0;
        $i = 0;
        foreach ($pages as $url => $clicks) {
            if ($i++ > 0) {
                $this->sleeper->sleepMs((int) config('seo.monitoring.key_page_delay_ms', 1000));
            }
            [$status, $problem] = $this->inspect($project, $url);
            $hash = sha1($url);
            $row = KeyPageCheck::query()->firstOrNew(['project_id' => $project->id, 'url_hash' => $hash]);
            $since = $problem === null ? null : ($row->problem === $problem && $row->problem_since !== null ? $row->problem_since : $now);
            $row->fill(['url' => $url, 'status_code' => $status, 'previous_problem' => $row->exists ? $row->problem : null, 'problem' => $problem,
                'problem_since' => $since, 'clicks_28d' => $clicks, 'checked_at' => $now])->save();
            $problems += $problem === null ? 0 : 1;
        }
        // Pages that are no longer key pages are forgotten, so they cannot keep an alert open.
        KeyPageCheck::query()->where('project_id', $project->id)->whereNotIn('url_hash', array_map('sha1', array_keys($pages)) ?: ['-'])->delete();

        return ['checked' => count($pages), 'problems' => $problems];
    }

    /** @return array<string, int> url => clicks in the last 28 days (home page first) */
    public function keyPages(Project $project): array
    {
        $domain = mb_strtolower((string) $project->domain);
        $home = rtrim((string) ($project->base_url ?: 'https://'.$domain), '/').'/';
        $rows = DB::table('search_metrics')->where('project_id', $project->id)->where('search_appearance', '')
            ->where('date', '>=', Clock::now()->subDays(28)->toDateString())
            ->groupBy('page_hash')->selectRaw('MIN(page_url) AS url, SUM(clicks) AS clicks')->orderByRaw('SUM(clicks) DESC')
            ->limit((int) config('seo.monitoring.key_pages', 50) * 2)->get();
        $out = [$home => 0];
        foreach ($rows as $r) {
            $host = mb_strtolower((string) parse_url((string) $r->url, PHP_URL_HOST));
            if (! in_array($host, [$domain, 'www.'.$domain], true) || ! preg_match('~^https?://~i', (string) $r->url)) {
                continue;   // only the project's own pages
            }
            $out[(string) $r->url] = max($out[(string) $r->url] ?? 0, (int) $r->clicks);
            if (count($out) > (int) config('seo.monitoring.key_pages', 50)) {
                break;
            }
        }

        return $out;
    }

    /** @return array{0: ?int, 1: ?string} status, problem (null = fine) */
    private function inspect(Project $project, string $url): array
    {
        $r = $this->http->fetch($url, new FetchOptions(followRedirects: false, maxBodyKb: 512));
        if ($r->status === null) {
            return [null, 'unreachable'];
        }
        $s = $r->status;
        if ($s === 404 || $s === 410) {
            return [$s, 'not_found'];
        }
        if ($s >= 500) {
            return [$s, 'server_error'];
        }
        if ($s >= 300 && $s < 400) {
            return [$s, 'redirect'];
        }
        if ($s >= 200 && $s < 300) {
            $robots = mb_strtolower((string) $r->header('x-robots-tag'));
            $meta = str_contains((string) $r->contentType, 'html') || $r->contentType === null ? (string) $this->parser->parse($r->body, $r->finalUrl, (string) $project->domain)->robotsMeta : '';
            if (str_contains($robots, 'noindex') || str_contains($meta, 'noindex')) {
                return [$s, 'noindex'];
            }
        }

        return [$s, null];
    }
}
