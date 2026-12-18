<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Contracts\RecommendationActionLookup;
use App\Models\ContentGap;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\Keyword;
use App\Models\KeywordGap;
use App\Models\Opportunity;
use App\Models\Page;
use App\Models\Project;
use App\Models\Recommendation;
use Illuminate\Support\Collection;

/**
 * Real links for a recommendation (M8.10): where its evidence comes from, and the Action Center action it created. A link exists only when
 * the stored record is still there and belongs to the project; anything else stays plain text. Nothing here builds a URL from model text:
 * page links come from a crawled page found by its exact stored URL, the other links are the project's own pages.
 */
class RecommendationLinks
{
    public function __construct(private RecommendationActionLookup $actions) {}

    /**
     * @param  Collection<int, Recommendation>  $recs
     * @return array<int, array{sources: list<array{label: string, href: string}>, evidence: list<array{text: string, href: string|null}>, action: array{id: int, status: string, href: string}|null}>
     */
    public function for(Project $project, Collection $recs): array
    {
        if ($recs->isEmpty()) {
            return [];
        }
        $latest = Crawl::query()->where('project_id', $project->id)->where('status', 'completed')->orderByDesc('finished_at')->orderByDesc('id')->value('id');
        $crawlIds = Crawl::query()->where('project_id', $project->id)->pluck('id');

        $pageIds = $recs->pluck('page_id')->filter()->unique()->all();
        $pages = $pageIds === [] ? collect() : Page::query()->whereIn('id', $pageIds)->whereIn('crawl_id', $crawlIds)->get(['id', 'crawl_id', 'url'])->keyBy('id');
        $issueIds = $recs->pluck('issue_id')->filter()->unique()->all();
        $issues = $issueIds === [] ? collect() : Issue::query()->where('project_id', $project->id)->whereIn('id', $issueIds)->get(['id', 'rule_code'])->keyBy('id');
        $oppIds = $recs->pluck('opportunity_id')->filter()->unique()->all();
        $opps = $oppIds === [] ? collect() : Opportunity::query()->where('project_id', $project->id)->whereIn('id', $oppIds)->pluck('id')->flip();

        // Evidence that names a crawled page: the first URL or path of the line, matched exactly against the latest crawl.
        $candidates = [];
        foreach ($recs as $r) {
            foreach ((array) $r->evidence as $e) {
                if (($u = $this->urlIn((string) $e)) !== null) {
                    $candidates[$u] = true;
                }
            }
        }
        $byUrl = $candidates === [] || $latest === null ? collect() : Page::query()->where('crawl_id', $latest)->whereIn('url', array_keys($candidates))->get(['id', 'crawl_id', 'url'])->keyBy('url');
        $keywords = Keyword::query()->where('project_id', $project->id)->pluck('keyword')->map(fn ($k) => mb_strtolower((string) $k))->flip();
        $actions = $this->actions->forRecommendations($project, $recs->pluck('id')->map(fn ($i) => (int) $i)->all());

        $out = [];
        foreach ($recs as $r) {
            $sources = [];
            if ($r->page_id !== null && $pages->has($r->page_id)) {
                $p = $pages[$r->page_id];
                $sources[] = ['label' => __('Page: :u', ['u' => $p->url]), 'href' => route('crawls.pages.show', [$project, $p->crawl_id, $p->id])];
            }
            if ($r->issue_id !== null && $issues->has($r->issue_id)) {
                $sources[] = ['label' => __('Audit rule :c', ['c' => $issues[$r->issue_id]->rule_code]), 'href' => route('audit.rule', [$project, $issues[$r->issue_id]->rule_code])];
            }
            if ($r->opportunity_id !== null && $opps->has($r->opportunity_id)) {
                $sources[] = ['label' => __('Search opportunity (Keywords)'), 'href' => route('keywords.index', $project)];
            }
            if ($r->keyword_gap_id !== null || $r->content_gap_id !== null) {
                $exists = $r->content_gap_id !== null ? ContentGap::query()->where('project_id', $project->id)->whereKey($r->content_gap_id)->exists() : KeywordGap::query()->where('project_id', $project->id)->whereKey($r->keyword_gap_id)->exists();
                if ($exists) {
                    $sources[] = ['label' => $r->content_gap_id !== null ? __('Content gap (Competitors)') : __('Keyword gap (Competitors)'), 'href' => route('competitors.index', $project)];
                }
            }
            $evidence = [];
            foreach ((array) $r->evidence as $e) {
                $text = (string) $e;
                $href = null;
                if (($u = $this->urlIn($text)) !== null && $byUrl->has($u)) {
                    $pg = $byUrl[$u];
                    $href = route('crawls.pages.show', [$project, $pg->crawl_id, $pg->id]);
                } elseif (preg_match('/^Keyword: "(.+)"$/u', $text, $m) === 1 && $keywords->has(mb_strtolower($m[1]))) {
                    $href = route('keywords.index', $project);
                }
                $evidence[] = ['text' => $text, 'href' => $href];
            }
            $out[$r->id] = [
                'sources' => $sources, 'evidence' => $evidence, 'action' => $actions[$r->id] ?? null,
            ];
        }

        return $out;
    }

    private function urlIn(string $text): ?string
    {
        return preg_match('~(https?://[^\s]+|(?<![\w.])/[^\s]*)~u', $text, $m) === 1 ? rtrim($m[1], '.,;)') : null;
    }
}
