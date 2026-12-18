<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Crawl;
use App\Models\InternalLinkSuggestion;
use App\Models\Keyword;
use App\Models\Opportunity;
use App\Models\Page;
use App\Models\PageLink;
use App\Models\Project;
use App\Services\Competitors\TopicExtractor;

/**
 * Internal linking engine (guide M8.8). No model call: pages of the latest completed crawl are compared by TF-IDF over their title, headings,
 * description and opening text. For each target page that needs links (orphans first, then pages with few inbound links or a search
 * opportunity) the most similar pages that do not link to it yet become source candidates. Self links, duplicates, links that already exist and
 * more than `max_per_source` suggestions per source page are avoided. Decisions (accepted / dismissed) survive a re-run.
 */
class InternalLinkSuggester
{
    public function __construct(private TopicExtractor $topics) {}

    /** @return int suggestions now waiting for a decision */
    public function run(Project $project): int
    {
        $crawl = Crawl::query()->where('project_id', $project->id)->where('status', 'completed')->orderByDesc('finished_at')->orderByDesc('id')->first();
        if ($crawl === null) {
            return 0;
        }
        $cfg = (array) config('seo.ai.links');
        $pages = Page::query()->where('crawl_id', $crawl->id)->where('is_indexable', true)->where('status_code', 200)->orderBy('id')->limit((int) $cfg['max_pages'])->get()->keyBy('id');
        if ($pages->count() < 2) {
            InternalLinkSuggestion::query()->where('project_id', $project->id)->where('status', 'suggested')->delete();

            return 0;
        }
        $tf = [];
        foreach ($pages as $id => $p) {
            $tf[$id] = $this->topics->terms($p->title, $this->headings($p), $p->meta_description, $p->text_excerpt, $p->lang, 25);
        }
        $vec = $this->topics->tfidf($tf);

        $linked = [];
        PageLink::query()->where('crawl_id', $crawl->id)->where('is_internal', true)->whereNotNull('to_page_id')->select(['from_page_id', 'to_page_id'])->orderBy('id')
            ->chunk(2000, function ($rows) use (&$linked) {
                foreach ($rows as $r) {
                    $linked[$r->from_page_id.'>'.$r->to_page_id] = true;
                }
            });
        $oppUrls = array_flip(Opportunity::query()->where('project_id', $project->id)->where('status', 'open')->whereNotNull('url')->pluck('url')->all());
        $keywordFor = Keyword::query()->where('project_id', $project->id)->whereNotNull('target_url')->orderByDesc('current_clicks')->get()->unique('target_url')->pluck('keyword', 'target_url')->all();

        $targets = $pages->sortByDesc(fn (Page $p) => ($p->is_orphan ? 3.0 : 0.0) + (isset($oppUrls[$p->url]) ? 2.0 : 0.0) + 1 / (1 + $p->inbound_links))
            ->filter(fn (Page $p) => $p->is_orphan || $p->inbound_links < 3 || isset($oppUrls[$p->url]))->take((int) $cfg['max_targets']);

        $perSource = [];
        $found = [];
        foreach ($targets as $t) {
            $cands = [];
            foreach ($pages as $sid => $s) {
                if ($sid === $t->id || isset($linked[$sid.'>'.$t->id]) || ($perSource[$sid] ?? 0) >= (int) $cfg['max_per_source'] || $s->url === $t->url) {
                    continue;
                }
                $sim = TopicExtractor::cosine($vec[$sid], $vec[$t->id]);
                if ($sim >= (float) $cfg['min_similarity']) {
                    $cands[$sid] = $sim;
                }
            }
            arsort($cands);
            foreach (array_slice($cands, 0, (int) $cfg['per_target'], true) as $sid => $sim) {
                if (($perSource[$sid] ?? 0) >= (int) $cfg['max_per_source']) {
                    continue;
                }
                $s = $pages[$sid];
                $perSource[$sid] = ($perSource[$sid] ?? 0) + 1;
                $anchor = $this->anchor($t, $keywordFor[$t->url] ?? null);
                $shared = array_keys(array_slice(array_filter(array_intersect_key($vec[$t->id], $vec[$sid]), fn ($w) => $w > 0), 0, 50, true));
                usort($shared, fn ($a, $b) => ($vec[$t->id][$b] * $vec[$sid][$b]) <=> ($vec[$t->id][$a] * $vec[$sid][$a]));
                $reason = 'Both pages are about '.implode(', ', array_slice($shared, 0, 3)).'. '.($t->is_orphan ? 'The target page has no internal links at all.' : 'The target page has only '.$t->inbound_links.' internal link'.($t->inbound_links === 1 ? '' : 's').'.');
                $row = [
                    'source_url' => $s->url, 'source_title' => mb_substr((string) $s->title, 0, 255), 'target_url' => $t->url, 'target_title' => mb_substr((string) $t->title, 0, 255),
                    'anchor' => $anchor, 'needs_insertion' => ! $this->mentions($s, $anchor), 'reason' => mb_substr($reason, 0, 500), 'relevance' => (int) max(1, min(99, round($sim * 100))),
                ];
                $key = sha1($s->url).'>'.sha1($t->url);
                $found[$key] = true;
                $existing = InternalLinkSuggestion::query()->where('project_id', $project->id)->where('source_hash', sha1($s->url))->where('target_hash', sha1($t->url))->first();
                if ($existing === null) {
                    InternalLinkSuggestion::create($row + ['project_id' => $project->id, 'source_hash' => sha1($s->url), 'target_hash' => sha1($t->url), 'status' => 'suggested']);
                } elseif ($existing->status === 'suggested') {
                    $existing->update($row);
                }
            }
        }
        // Waiting suggestions that are no longer valid (the link exists now, or the pages changed) go away; decided ones stay.
        InternalLinkSuggestion::query()->where('project_id', $project->id)->where('status', 'suggested')->get()
            ->each(fn (InternalLinkSuggestion $r) => isset($found[$r->source_hash.'>'.$r->target_hash]) ? null : $r->delete());

        return InternalLinkSuggestion::query()->where('project_id', $project->id)->where('status', 'suggested')->count();
    }

    /** @return list<array{level: int, text: string}> */
    private function headings(Page $p): array
    {
        return (array) $p->headings;
    }

    /** The keyword the page targets, otherwise the first words of its title without the brand part. */
    private function anchor(Page $target, ?string $keyword): string
    {
        if ($keyword !== null && trim($keyword) !== '') {
            return mb_substr(trim($keyword), 0, 80);
        }
        $title = trim((string) (preg_split('/\s+[|\x{2013}\x{2014}-]\s+/u', (string) ($target->title ?: ((array) $target->h1)[0] ?? ''))[0] ?? ''));
        if ($title === '') {
            $title = trim(str_replace(['-', '_', '/'], ' ', (string) parse_url($target->url, PHP_URL_PATH)));
        }
        $words = array_slice(preg_split('/\s+/u', $title) ?: [], 0, 6);

        return mb_strtolower(mb_substr(implode(' ', $words), 0, 80)) ?: 'this page';
    }

    /** Whether the anchor phrase already occurs in what we know of the source text (title, headings, opening text). */
    private function mentions(Page $source, string $anchor): bool
    {
        $text = mb_strtolower($source->title.' '.implode(' ', array_column($this->headings($source), 'text')).' '.$source->text_excerpt);

        return str_contains($text, mb_strtolower($anchor));
    }
}
