<?php

declare(strict_types=1);

namespace App\Services\Competitors;

use App\Models\Competitor;
use App\Models\ContentGap;
use App\Models\Crawl;
use App\Models\GapCluster;
use App\Models\KeywordGap;
use App\Models\Opportunity;
use App\Models\Project;
use App\Services\Keywords\Providers\KeywordProviderManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Runs both gap analyzers for a project and stores the result (guide M7.5 / M7.6): keyword gaps, content gaps, topic clusters.
 * Re-running refreshes the detected gaps, keeps the status (open / planned / dismissed) a person chose, and removes gaps that are no longer found.
 * Only active competitors count. Only the keyword-difficulty lookup can use the network (the connected provider); it never blocks the analysis.
 */
class GapAnalysisService
{
    public function __construct(
        private KeywordGapAnalyzer $keywordGaps, private ContentGapAnalyzer $contentGaps, private ClusterBuilder $clusters, private TopicExtractor $topics,
        private KeywordProviderManager $providers, private CompetitorKeywordService $keywords,
    ) {}

    /** @return array{keyword_gaps: int, content_gaps: int, clusters: int} */
    public function run(Project $project, bool $useProvider = true): array
    {
        $active = Competitor::query()->where('project_id', $project->id)->where('status', 'active')->orderBy('id')->get();
        $withKeywords = $active->filter(fn (Competitor $c) => $c->keywords_fetched_at !== null)->values();
        $withPages = $active->filter(fn (Competitor $c) => $c->pages()->exists())->pluck('id')->all();

        $provider = $useProvider ? $this->providers->forProject($project) : null;
        $kw = $this->keywordGaps->analyze($project, $withKeywords, $provider, $this->providers->country($project));

        $crawlId = Crawl::query()->where('project_id', $project->id)->where('status', 'completed')->orderByDesc('finished_at')->orderByDesc('id')->value('id');
        $declining = Opportunity::query()->where('project_id', $project->id)->where('type', 'declining')->where('status', 'open')->whereNotNull('url')->pluck('url')->all();
        $cg = $this->contentGaps->analyze($project, $withPages, $crawlId, $declining);

        // Clusters over both kinds of gap.
        $items = [];
        foreach ($kw as $g) {
            $items['k:'.$g['normalized']] = $this->topics->words($g['keyword']);
        }
        foreach ($cg as $g) {
            $items['c:'.$g['topic_hash']] = array_values(array_unique(array_merge($g['terms'], $this->topics->words($g['topic']))));
        }
        $built = $this->clusters->build($items);

        // A topic that only one competitor covers, inside a cluster that has a stronger gap, supports that gap instead of standing alone.
        $bestPerCluster = [];
        foreach ($cg as $g) {
            $cl = $built['assignment']['c:'.$g['topic_hash']] ?? null;
            if ($cl !== null) {
                $bestPerCluster[$cl] = max($bestPerCluster[$cl] ?? 0, $g['score']);
            }
        }
        foreach ($cg as &$g) {
            $cl = $built['assignment']['c:'.$g['topic_hash']] ?? null;
            if ($g['action'] === 'create_new' && count($g['competitor_ids']) === 1 && $cl !== null && ($bestPerCluster[$cl] ?? 0) > $g['score']) {
                $g['action'] = 'supporting';
            }
        }
        unset($g);

        DB::transaction(function () use ($project, $kw, $cg, $built, $active) {
            $now = Carbon::now();
            $this->storeClusters($project, $built['clusters']);
            $this->storeKeywordGaps($project, $kw, $built['assignment'], $now);
            $this->storeContentGaps($project, $cg, $built['assignment'], $now);
            foreach ($active as $c) {
                if ($c->keywords_fetched_at !== null) {
                    $c->forceFill(['shared_keywords' => $this->keywords->sharedKeywords($project, $c)])->save();
                }
            }
        });

        return ['keyword_gaps' => count($kw), 'content_gaps' => count($cg), 'clusters' => count($built['clusters'])];
    }

    /** @param list<array{key: string, name: string, pillar: string, terms: list<string>}> $clusters */
    private function storeClusters(Project $project, array $clusters): void
    {
        $keys = array_column($clusters, 'key');
        GapCluster::query()->where('project_id', $project->id)->whereNotIn('key', $keys ?: [''])->delete();
        foreach ($clusters as $c) {
            GapCluster::query()->updateOrCreate(['project_id' => $project->id, 'key' => $c['key']], ['name' => $c['name'], 'pillar' => $c['pillar'], 'terms' => $c['terms']]);
        }
    }

    private function storeKeywordGaps(Project $project, array $gaps, array $assignment, Carbon $now): void
    {
        $existing = KeywordGap::query()->where('project_id', $project->id)->get()->keyBy('normalized');
        $kept = [];
        foreach ($gaps as $g) {
            $row = $existing[$g['normalized']] ?? new KeywordGap(['project_id' => $project->id, 'status' => 'open']);
            $row->fill([
                'project_id' => $project->id, 'keyword' => mb_substr($g['keyword'], 0, 255), 'normalized' => $g['normalized'], 'intent' => $g['intent'], 'volume' => $g['volume'],
                'difficulty' => $g['difficulty'] ?? ($row->exists ? $row->difficulty : null), 'cluster' => $assignment['k:'.$g['normalized']] ?? null,
                'our_position' => $g['our_position'], 'competitors' => $g['competitors'], 'score' => $g['score'], 'detected_at' => $now,
            ])->save();
            $kept[] = $row->id;
        }
        KeywordGap::query()->where('project_id', $project->id)->whereNotIn('id', $kept)->delete();
    }

    private function storeContentGaps(Project $project, array $gaps, array $assignment, Carbon $now): void
    {
        $existing = ContentGap::query()->where('project_id', $project->id)->get()->keyBy('topic_hash');
        $kept = [];
        foreach ($gaps as $g) {
            $row = $existing[$g['topic_hash']] ?? new ContentGap(['project_id' => $project->id, 'status' => 'open']);
            $row->fill([
                'project_id' => $project->id, 'topic' => mb_substr($g['topic'], 0, 255), 'topic_hash' => $g['topic_hash'], 'intent' => $g['intent'], 'cluster' => $assignment['c:'.$g['topic_hash']] ?? null,
                'competitor_ids' => $g['competitor_ids'], 'related_pages' => $g['related_pages'], 'content_type' => $g['content_type'], 'action' => $g['action'], 'similarity' => $g['similarity'],
                'our_page' => $g['our_page'], 'title' => mb_substr($g['title'], 0, 255), 'slug' => mb_substr($g['slug'], 0, 255), 'missing' => $g['missing'], 'score' => $g['score'], 'detected_at' => $now,
            ])->save();
            $kept[] = $row->id;
        }
        ContentGap::query()->where('project_id', $project->id)->whereNotIn('id', $kept)->delete();
    }
}
