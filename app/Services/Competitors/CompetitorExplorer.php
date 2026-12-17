<?php

declare(strict_types=1);

namespace App\Services\Competitors;

use App\Models\Competitor;
use App\Models\CompetitorSuggestion;
use App\Models\ContentGap;
use App\Models\Crawl;
use App\Models\GapCluster;
use App\Models\Keyword;
use App\Models\KeywordGap;
use App\Models\Page;
use App\Models\Project;
use App\Models\User;
use App\Services\Access\ProjectAccess;
use App\Services\Keywords\Providers\KeywordProviderManager;
use Illuminate\Support\Carbon;

/**
 * Builds the `$cp` array the Competitors & Gaps screens read (shape in docs/MODULE7_FRONTEND.md). Read only. The lists are capped
 * (competitors by the plan, gaps by `max_gaps`), so the page filters, sorts and pages them in the browser. Everything that comes from other
 * websites (names, titles, headings, notes) is returned as plain text and escaped by the views.
 */
class CompetitorExplorer
{
    public function __construct(private CompetitorManager $manager, private KeywordProviderManager $providers, private ProjectAccess $access) {}

    /** @return array<string, mixed> */
    public function page(Project $project, ?User $user): array
    {
        $competitors = Competitor::query()->where('project_id', $project->id)->with(['pages' => fn ($q) => $q->orderByDesc('word_count')->limit(50)])->orderBy('id')->get();
        $crawl = Crawl::query()->where('project_id', $project->id)->where('status', 'completed')->orderByDesc('finished_at')->orderByDesc('id')->first();
        $ranking = Keyword::query()->where('project_id', $project->id)->where('current_impressions', '>', 0)->whereNotNull('current_position');
        $latest = max(array_filter([
            KeywordGap::query()->where('project_id', $project->id)->max('detected_at'), ContentGap::query()->where('project_id', $project->id)->max('detected_at'),
        ]) ?: [null]);
        $provider = $this->providers->forProject($project) !== null;
        $stale = Carbon::now()->subMinutes((int) config('seo.competitors.stale_after_minutes'));

        $rows = $competitors->map(function (Competitor $c) use ($stale) {
            $busy = in_array($c->crawl_status, ['queued', 'running'], true);
            // A refresh that has not moved for a long time was lost (worker stopped): show it as failed so it can be started again.
            $status = $busy && $c->updated_at !== null && $c->updated_at < $stale ? 'failed' : $c->crawl_status;

            return [
                'id' => $c->id, 'name' => $c->name, 'domain' => $c->domain, 'source' => $c->source, 'status' => $c->status, 'crawl' => $status,
                'last_crawled' => $c->last_crawled_at?->toDateString(), 'pages_found' => $c->pages_found, 'keywords_found' => $c->keywords_found, 'shared_keywords' => $c->shared_keywords,
                'avg_position' => $c->avg_position, 'note' => $status === 'failed' && $busy ? __('The last refresh did not finish. Start it again.') : $c->note, 'topics' => (array) $c->topics,
                'pages' => $c->pages->map(fn ($p) => ['url' => $p->url, 'title' => $p->title ?: $p->url, 'words' => $p->word_count, 'schema' => ((array) $p->schema_types)[0] ?? '—', 'topics' => array_slice(array_keys((array) $p->topics), 0, 3), 'links' => $p->internal_links])->all(),
            ];
        })->all();

        return [
            'meta' => [
                'plan_limit' => $this->manager->limit($project), 'gap_similarity_threshold' => (float) config('seo.competitors.gap_similarity_threshold'),
                'our_pages' => $crawl === null ? 0 : Page::query()->where('crawl_id', $crawl->id)->where('is_indexable', true)->count(),
                'our_ranking_keywords' => (clone $ranking)->count(), 'our_avg_position' => round((float) (clone $ranking)->avg('current_position'), 1),
                'generated' => $latest !== null ? Carbon::parse($latest)->toDateString() : null, 'provider' => $provider, 'has_crawl' => $crawl !== null,
                'can_manage' => $user !== null && $this->access->can($user, $project, 'manage'),
                'busy' => collect($rows)->contains(fn ($r) => in_array($r['crawl'], ['queued', 'running'], true)),
            ],
            'project' => ['domain' => $project->domain],
            'intents' => ['informational' => 'Informational', 'commercial' => 'Commercial', 'transactional' => 'Transactional', 'navigational' => 'Navigational', 'local' => 'Local', 'unclear' => 'Unclear'],
            'content_types' => ['blog_post' => 'Blog post', 'landing_page' => 'Landing page', 'comparison' => 'Comparison', 'guide' => 'Guide', 'faq' => 'FAQ', 'category_page' => 'Category page'],
            'actions' => ['create_new' => 'Create new article', 'improve_existing' => 'Improve existing page', 'expand_subtopics' => 'Expand missing subtopics', 'refresh' => 'Refresh outdated content', 'supporting' => 'Supporting content'],
            'clusters' => GapCluster::query()->where('project_id', $project->id)->orderBy('id')->get()->map(fn ($c) => ['key' => $c->key, 'name' => $c->name, 'pillar' => $c->pillar, 'terms' => (array) $c->terms])->all(),
            'competitors' => $rows,
            'suggestions' => $provider ? CompetitorSuggestion::query()->where('project_id', $project->id)->where('status', 'pending')->orderByDesc('shared_keywords')->get()
                ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'domain' => $s->domain, 'shared_keywords' => $s->shared_keywords, 'overlap' => $s->overlap])->all() : [],
            'keyword_gaps' => KeywordGap::query()->where('project_id', $project->id)->orderByDesc('score')->orderBy('id')->get()->map(fn (KeywordGap $g) => $this->keywordGap($g, $provider))->all(),
            'content_gaps' => ContentGap::query()->where('project_id', $project->id)->orderByDesc('score')->orderBy('id')->get()->map(fn (ContentGap $g) => $this->contentGap($g))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function keywordGap(KeywordGap $g, bool $provider): array
    {
        return [
            'id' => $g->id, 'keyword' => $g->keyword, 'intent' => $g->intent ?? 'unclear', 'volume' => $provider ? $g->volume : null, 'difficulty' => $provider ? $g->difficulty : null,
            'cluster' => $g->cluster, 'our_position' => $g->our_position, 'competitors' => (array) $g->competitors, 'score' => $g->score, 'status' => $g->status,
        ];
    }

    /** @return array<string, mixed> */
    public function contentGap(ContentGap $g): array
    {
        $path = $g->our_page === null ? null : (((string) parse_url($g->our_page, PHP_URL_PATH) ?: '/').(($q = parse_url($g->our_page, PHP_URL_QUERY)) ? '?'.$q : ''));

        return [
            'id' => $g->id, 'topic' => $g->topic, 'intent' => $g->intent ?? 'unclear', 'cluster' => $g->cluster, 'competitors' => array_map('intval', (array) $g->competitor_ids), 'related_pages' => $g->related_pages,
            'content_type' => $g->content_type, 'action' => $g->action, 'similarity' => $g->similarity, 'our_page' => $path, 'title' => $g->title, 'slug' => $g->slug, 'missing' => (array) $g->missing,
            'score' => $g->score, 'status' => $g->status,
        ];
    }
}
