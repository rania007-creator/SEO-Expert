<?php

declare(strict_types=1);

namespace App\Services\Monitoring\AlertRules;

use App\Enums\AlertSeverity;
use App\Models\Alert;
use App\Models\KeyPageCheck;
use App\Models\Project;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Pages that newly have a problem (404, server error, noindex). Two sources: the latest analysed crawl compared with the one before (a page
 * that already had the problem then is not new), and the daily key-page checks between crawls. A page stays on the alert while it still has
 * the problem; the alert resolves when none is left. One alert per kind of problem, listing the pages.
 */
abstract class PageProblemRule implements AlertRule
{
    /** The matching pages of one crawl. */
    abstract protected function crawlFilter(Builder $q): Builder;

    abstract protected function keyProblem(): string;

    /**
     * @param  list<string>  $sample
     * @return array{0: string, 1: string} title, message
     */
    abstract protected function describe(int $count, array $sample): array;

    public function evaluate(Project $project): array
    {
        [$latest, $previous] = Crawls::lastTwo($project);
        $pages = [];   // hash => [url, clicks]
        if ($latest !== null) {
            $now = $this->crawlFilter(DB::table('pages')->where('crawl_id', $latest->id))->pluck('url', 'url_hash');
            $before = $previous === null ? collect() : $this->crawlFilter(DB::table('pages')->where('crawl_id', $previous->id))->pluck('url', 'url_hash');
            $open = Alert::query()->where('project_id', $project->id)->where('type', $this->type()->value)->where('status', '!=', 'resolved')->latest('id')->first();
            $listed = array_flip((array) ($open?->data['hashes'] ?? []));
            foreach ($now as $hash => $url) {
                // new since the previous crawl (a first crawl has nothing to compare with), or already on the open alert and still broken
                if (($previous !== null && ! $before->has($hash)) || isset($listed[$hash])) {
                    $pages[$hash] = ['url' => (string) $url, 'clicks' => 0];
                }
            }
        }
        foreach (KeyPageCheck::query()->where('project_id', $project->id)->where('problem', $this->keyProblem())->get() as $k) {
            $pages[$k->url_hash] = ['url' => $k->url, 'clicks' => $k->clicks_28d];
        }
        if ($pages === []) {
            return [];
        }
        uasort($pages, fn ($a, $b) => $b['clicks'] <=> $a['clicks']);
        $hashes = array_keys($pages);
        sort($hashes);
        $important = collect($pages)->contains(fn ($p) => $p['clicks'] > 0);
        [$title, $message] = $this->describe(count($pages), array_slice(array_column($pages, 'url'), 0, 5));

        return [new AlertFinding('pages', $important ? AlertSeverity::Critical : AlertSeverity::Warning, $title, $message,
            ['count' => count($pages), 'pages' => array_slice(array_values($pages), 0, 50), 'hashes' => $hashes, 'crawl_id' => $latest?->id], sha1(implode(',', $hashes)))];
    }
}
