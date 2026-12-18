<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Competitor;
use App\Models\CompetitorPage;
use App\Models\ContentGap;
use App\Models\ContentSuggestion;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\KeywordGap;
use App\Models\Opportunity;
use App\Models\Page;
use App\Models\Project;
use App\Services\Audit\RuleRegistry;
use App\Services\Competitors\TopicExtractor;

/**
 * The other Content Assistant modes (M8.7): article ideas, content expansion and content refresh. They never call a model: every line is a
 * template filled with values read from the project's own stored data (content gaps, keyword gaps, search opportunities, the latest crawl,
 * competitor pages). A figure is shown only when it is stored; when the data is not enough the answer says so (`insufficient`) and nothing
 * is invented. Results are saved as a `content_suggestion` whose items a person may edit (title and text). The brief mode stays in
 * `ContentAssistant`.
 */
class ContentModes
{
    public const MODES = ['article_ideas' => 'Article ideas', 'expansion' => 'Content expansion', 'refresh' => 'Content refresh'];

    public function __construct(private TopicExtractor $topics, private RuleRegistry $rules) {}

    /**
     * @param  array{mode: string, topic?: string|null, url?: string|null}  $in
     * @return array<string, mixed> the result as the page shows it (with `id` and `status`)
     */
    public function generate(Project $project, ?int $userId, array $in): array
    {
        $mode = $in['mode'];
        $topic = isset($in['topic']) ? trim((string) preg_replace('/\s+/u', ' ', (string) $in['topic'])) : '';
        $url = isset($in['url']) && trim((string) $in['url']) !== '' ? trim((string) $in['url']) : null;
        $r = match ($mode) {
            'article_ideas' => $this->ideas($project, $topic),
            'expansion' => $this->expansion($project, $url),
            default => $this->refresh($project, $url),
        };
        $body = [
            'mode' => $mode, 'mode_label' => self::MODES[$mode], 'type_label' => self::MODES[$mode], 'source' => 'template', 'notice' => null,
            'keyword' => $mode === 'article_ideas' ? ($topic !== '' ? $topic : __('All topics')) : (string) $url,
            'url' => $url ?? '', 'items' => $r['items'], 'based_on' => $r['based_on'], 'insufficient' => $r['items'] === [], 'message' => $r['message'],
        ];
        $row = ContentSuggestion::create(['project_id' => $project->id, 'user_id' => $userId, 'type' => $mode, 'keyword' => mb_substr((string) $body['keyword'], 0, 120), 'page_url' => $url, 'tone' => 'clear', 'length' => 'medium', 'source' => 'template', 'body' => $body, 'status' => 'draft']);

        return ['id' => $row->id, 'status' => 'draft'] + $body;
    }

    /** @return array{items: list<array<string, mixed>>, based_on: list<string>, message: string} */
    private function ideas(Project $project, string $topic): array
    {
        $words = $topic !== '' ? $this->topics->words($topic, $project->language) : [];
        $match = fn (string $text) => $words === [] || count(array_intersect($words, $this->topics->words($text, $project->language))) >= 1;
        $items = [];
        $gaps = ContentGap::query()->where('project_id', $project->id)->where('status', 'open')->orderByDesc('score')->limit(60)->get();
        $verb = ['create_new' => 'Create a page about', 'improve_existing' => 'Improve your page on', 'expand_subtopics' => 'Cover more subtopics of', 'refresh' => 'Refresh your content on', 'support_existing' => 'Support your page on'];
        foreach ($gaps as $g) {
            if (! $match($g->topic)) {
                continue;
            }
            $n = count((array) $g->competitor_ids);
            $missing = array_slice((array) $g->missing, 0, 6);
            $items[] = [
                'title' => ($verb[$g->action] ?? 'Write about').' “'.mb_substr($g->topic, 0, 80).'”',
                'text' => $n.' competitor'.($n === 1 ? '' : 's').' cover this topic'.($g->our_page ? '; your page '.$g->our_page.' covers it only partly' : ' and your site has no page about it').'.'.($missing !== [] ? ' Missing subtopics: '.implode(', ', $missing).'.' : ''),
                'why' => 'Content gap, score '.$g->score.' of 100', 'ref' => ['kind' => 'content_gap', 'id' => $g->id], 'score' => (int) $g->score,
            ];
        }
        $seen = array_map(fn ($i) => mb_strtolower($i['title']), $items);
        foreach (KeywordGap::query()->where('project_id', $project->id)->where('status', 'open')->orderByDesc('score')->limit(60)->get() as $g) {
            if (! $match($g->keyword)) {
                continue;
            }
            $n = count((array) $g->competitors);
            $title = 'Write an article for “'.mb_substr($g->keyword, 0, 80).'”';
            if (in_array(mb_strtolower($title), $seen, true)) {
                continue;
            }
            $items[] = [
                'title' => $title,
                'text' => $n.' competitor'.($n === 1 ? '' : 's').' rank for this keyword and '.($g->our_position !== null ? 'you rank at position '.round((float) $g->our_position, 1).'.' : 'you do not rank for it.'),
                'why' => 'Keyword gap, score '.$g->score.' of 100', 'ref' => ['kind' => 'keyword_gap', 'id' => $g->id], 'score' => (int) $g->score,
            ];
        }
        foreach (Opportunity::query()->where('project_id', $project->id)->where('status', 'open')->whereNull('url')->whereIn('type', ['quick_win', 'rising'])->orderByDesc('score')->limit(20)->get() as $o) {
            if ($match($o->query)) {
                $items[] = ['title' => 'Write a page for “'.mb_substr($o->query, 0, 80).'”', 'text' => (string) $o->evidence, 'why' => 'Search opportunity, score '.$o->score.' of 100', 'ref' => ['kind' => 'opportunity', 'id' => $o->id], 'score' => (int) $o->score];
            }
        }
        usort($items, fn ($a, $b) => $b['score'] <=> $a['score']);
        $items = array_map(fn ($i) => array_diff_key($i, ['score' => 1]), array_slice($items, 0, 10));

        return [
            'items' => $items, 'based_on' => $items === [] ? [] : array_values(array_filter([__('Content gaps'), __('Keyword gaps'), __('Search opportunities')])),
            'message' => $items === [] ? ($topic !== '' ? __('No stored gap or opportunity matches “:t”. Try a broader topic, or run a competitor analysis first.', ['t' => $topic]) : __('Not enough data for article ideas yet: there are no open content gaps, keyword gaps or search opportunities. Add competitors and run an analysis, or sync Search Console.')) : '',
        ];
    }

    /** @return array{items: list<array<string, mixed>>, based_on: list<string>, message: string} */
    private function expansion(Project $project, ?string $url): array
    {
        [$page, $msg] = $this->page($project, $url);
        if ($page === null) {
            return ['items' => [], 'based_on' => [], 'message' => $msg];
        }
        $items = [];
        $based = [__('Page of your latest crawl')];
        $headingText = mb_strtolower(implode(' ', array_merge([(string) $page->title], array_map('strval', (array) $page->h1), array_column((array) $page->headings, 'text'))));
        $pageWords = $this->topics->words($headingText, $project->language);

        // 1. subtopics competitors cover (a stored content gap about this page / topic) that the page does not mention
        foreach (ContentGap::query()->where('project_id', $project->id)->where('status', '!=', 'dismissed')->orderByDesc('score')->limit(60)->get() as $g) {
            $related = ! empty($g->our_page) && ($g->our_page === $page->url || str_ends_with($page->url, (string) $g->our_page)) || $this->overlaps($this->topics->words($g->topic, $project->language), $pageWords);
            if (! $related) {
                continue;
            }
            foreach (array_slice((array) $g->missing, 0, 6) as $sub) {
                if (! str_contains($headingText, mb_strtolower((string) $sub))) {
                    $items[] = ['title' => 'Add a section: '.mb_convert_case((string) $sub, MB_CASE_TITLE), 'text' => count((array) $g->competitor_ids).' competitor page(s) about “'.$g->topic.'” cover this and the page does not mention it yet.', 'why' => 'Content gap “'.mb_substr($g->topic, 0, 60).'”', 'ref' => ['kind' => 'content_gap', 'id' => $g->id]];
                }
            }
            $based[] = __('Content gap: :t', ['t' => $g->topic]);
        }
        // 2. searches the page already earns impressions for (stored opportunity on this URL)
        foreach (Opportunity::query()->where('project_id', $project->id)->where('status', 'open')->where('url', $page->url)->whereIn('type', ['quick_win', 'low_ctr', 'rising'])->orderByDesc('score')->limit(4)->get() as $o) {
            $items[] = ['title' => 'Answer the search “'.mb_substr($o->query, 0, 80).'” in its own section', 'text' => (string) $o->evidence, 'why' => 'Search opportunity, score '.$o->score.' of 100', 'ref' => ['kind' => 'opportunity', 'id' => $o->id]];
        }
        if ($items !== [] || $page->word_count > 0) {
            // 3. length compared with competitor pages on the same topic (their stored word counts)
            $counts = $this->competitorWordCounts($project, $pageWords);
            if (count($counts) >= 2) {
                sort($counts);
                $median = (int) $counts[intdiv(count($counts), 2)];
                if ($median > (int) $page->word_count) {
                    $items[] = ['title' => 'Extend the page by about '.($median - (int) $page->word_count).' words', 'text' => 'This page has '.$page->word_count.' words; '.count($counts).' competitor pages on the same topic have a median of '.$median.' words.', 'why' => 'Competitor pages (stored word counts)', 'ref' => null];
                    $based[] = __(':n competitor pages', ['n' => count($counts)]);
                }
            }
        }

        return ['items' => $items, 'based_on' => array_values(array_unique($based)), 'message' => $items === [] ? __('Not enough data to suggest an expansion for :u: no missing subtopics, search queries or competitor pages were found for it.', ['u' => $page->url]) : ''];
    }

    /** @return array{items: list<array<string, mixed>>, based_on: list<string>, message: string} */
    private function refresh(Project $project, ?string $url): array
    {
        [$page, $msg] = $this->page($project, $url);
        if ($page === null) {
            return ['items' => [], 'based_on' => [], 'message' => $msg];
        }
        $items = [];
        $based = [__('Page of your latest crawl')];
        foreach (Issue::query()->where('project_id', $project->id)->where('crawl_id', $page->crawl_id)->where('page_id', $page->id)->where('status', 'open')->orderBy('id')->limit(12)->get() as $i) {
            $ev = (array) $i->evidence;
            $title = $this->rules->has($i->rule_code) ? $this->rules->get($i->rule_code)->title() : $i->rule_code;
            $items[] = ['title' => 'Fix: '.$title, 'text' => trim((string) ($ev['details'] ?? (isset($ev['current']) && is_scalar($ev['current']) ? 'Now: '.$ev['current'] : ''))) ?: 'An open audit finding on this page.', 'why' => 'Audit rule '.$i->rule_code.', severity '.$i->severity->value, 'ref' => ['kind' => 'issue', 'id' => $i->id]];
        }
        if ($items !== []) {
            $based[] = __('Open audit findings');
        }
        foreach (Opportunity::query()->where('project_id', $project->id)->where('status', 'open')->where('url', $page->url)->whereIn('type', ['declining', 'low_ctr', 'quick_win'])->orderByDesc('score')->limit(5)->get() as $o) {
            $items[] = ['title' => ['declining' => 'Win back lost rankings for', 'low_ctr' => 'Rewrite the title and description for', 'quick_win' => 'Push over the first page:'][$o->type].' “'.mb_substr($o->query, 0, 80).'”', 'text' => (string) $o->evidence, 'why' => 'Search opportunity, score '.$o->score.' of 100', 'ref' => ['kind' => 'opportunity', 'id' => $o->id]];
            $based[] = __('Search Console opportunities');
        }
        foreach (ContentGap::query()->where('project_id', $project->id)->where('status', 'open')->where('our_page', '!=', '')->whereNotNull('our_page')->orderByDesc('score')->limit(60)->get() as $g) {
            if ($g->our_page === $page->url || str_ends_with($page->url, (string) $g->our_page)) {
                $m = array_slice((array) $g->missing, 0, 5);
                $items[] = ['title' => 'Update the page on “'.mb_substr($g->topic, 0, 80).'”', 'text' => 'Competitors cover it better.'.($m !== [] ? ' Missing: '.implode(', ', $m).'.' : ''), 'why' => 'Content gap, score '.$g->score.' of 100', 'ref' => ['kind' => 'content_gap', 'id' => $g->id]];
                $based[] = __('Content gaps');
            }
        }

        return ['items' => $items, 'based_on' => array_values(array_unique($based)), 'message' => $items === [] ? __('Nothing to refresh on :u based on stored data: no open audit findings, declining searches or content gaps.', ['u' => $page->url]) : ''];
    }

    /** @return array{0: Page|null, 1: string} */
    private function page(Project $project, ?string $url): array
    {
        if ($url === null) {
            return [null, __('Enter the page address (for example /guides/trail-shoes).')];
        }
        $crawl = Crawl::query()->where('project_id', $project->id)->where('status', 'completed')->orderByDesc('finished_at')->orderByDesc('id')->first();
        if ($crawl === null) {
            return [null, __('No completed crawl yet: crawl the website first so the page can be read.')];
        }
        $path = str_starts_with($url, '/') ? $url : (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        $page = Page::query()->where('crawl_id', $crawl->id)->where(fn ($q) => $q->where('url', $url)->orWhere('url', 'like', '%'.addcslashes($path, '%_\\')))->orderBy('id')->first();

        return $page === null ? [null, __('That page was not found in the latest crawl. Check the address.')] : [$page, ''];
    }

    /**
     * @param  list<string>  $a
     * @param  list<string>  $b
     */
    private function overlaps(array $a, array $b): bool
    {
        return $a !== [] && $b !== [] && count(array_intersect($a, $b)) >= max(1, (int) ceil(min(count($a), count($b)) * 0.67));
    }

    /**
     * @param  list<string>  $pageWords
     * @return list<int>
     */
    private function competitorWordCounts(Project $project, array $pageWords): array
    {
        $ids = Competitor::query()->where('project_id', $project->id)->where('status', 'active')->pluck('id');
        if ($ids->isEmpty() || $pageWords === []) {
            return [];
        }
        $out = [];
        foreach (CompetitorPage::query()->whereIn('competitor_id', $ids)->where('word_count', '>', 0)->whereNotNull('title')->orderByDesc('word_count')->limit(300)->get() as $p) {
            if ($this->overlaps($pageWords, $this->topics->words((string) $p->title, $project->language))) {
                $out[] = (int) $p->word_count;
            }
        }

        return array_slice($out, 0, 8);
    }
}
