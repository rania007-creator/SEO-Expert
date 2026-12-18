<?php

declare(strict_types=1);

namespace App\Services\Competitors;

use App\Models\CompetitorPage;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\Project;
use App\Services\Content\IntentClassifier;

/**
 * Content gaps and the rule-based content opportunity engine (guide M7.5 / M7.6).
 *
 * 1. Competitor pages are grouped into topics (TF-IDF cosine similarity between pages of all sites).
 * 2. A topic counts when at least two competitors cover it, or one competitor has `single_competitor_min_pages` related pages.
 * 3. The topic is compared with every page of the project's latest crawl. Closest page less similar than `gap_similarity_threshold`: nothing covers it
 *    ("create new article"). Otherwise the page exists and is judged: declining in Module 6 → "refresh outdated content"; much shorter than the competitors'
 *    pages → "improve existing page"; competitor subtopics missing from it → "expand missing subtopics". A page that passes all three is not a gap.
 * 4. Priority = competitor coverage x demand (the project's own Search Console impressions for the topic, Module 6) x ease of the action.
 * Pure of network and external services; reads the database through the models it is given.
 */
final class ContentGapAnalyzer
{
    private const BOILERPLATE = ['related posts', 'related articles', 'leave a reply', 'comments', 'share this', 'subscribe', 'newsletter', 'about the author', 'table of contents', 'contents', 'menu', 'navigation', 'footer', 'recent posts', 'categories', 'tags', 'search', 'follow us', 'contact us', 'sign up', 'cookie'];

    private const EASE = ['create_new' => 0.55, 'supporting' => 0.7, 'improve_existing' => 0.9, 'expand_subtopics' => 0.8, 'refresh' => 0.85];

    public function __construct(private TopicExtractor $topics, private IntentClassifier $intents) {}

    /**
     * @param  list<int>  $competitorIds  the active competitors that have pages
     * @param  list<string>  $decliningUrls  URLs of the project's pages Module 6 flags as declining
     * @return list<array<string, mixed>>
     */
    public function analyze(Project $project, array $competitorIds, ?int $crawlId, array $decliningUrls = []): array
    {
        if ($competitorIds === []) {
            return [];
        }
        $cfg = (array) config('seo.competitors');
        $minWords = (int) ($cfg['min_page_words'] ?? 60);

        $theirs = CompetitorPage::query()->whereIn('competitor_id', $competitorIds)->where('word_count', '>=', $minWords)->get()
            ->filter(fn (CompetitorPage $p) => ($path = parse_url($p->url, PHP_URL_PATH)) !== null && trim((string) $path, '/') !== '')   // a home page describes the brand, not a topic
            ->values();
        if ($theirs->isEmpty()) {
            return [];
        }
        $ours = $crawlId === null ? collect() : Page::query()->where('crawl_id', $crawlId)->where('is_indexable', true)->where('status_code', 200)->get(['id', 'url', 'title', 'headings', 'meta_description', 'text_excerpt', 'word_count', 'lang']);

        // One TF-IDF space for both sites, so their vectors are comparable.
        $docs = [];
        foreach ($theirs as $p) {
            $docs['c'.$p->id] = (array) $p->topics;
        }
        $ourWords = [];
        foreach ($ours as $p) {
            $docs['o'.$p->id] = $this->topics->terms($p->title, (array) $p->headings, $p->meta_description, $p->text_excerpt, $p->lang, (int) $cfg['topics_per_page']);
            $ourWords['o'.$p->id] = array_flip($this->topics->words(trim(($p->title ?? '').' '.implode(' ', array_map(fn ($h) => $h['text'] ?? '', (array) $p->headings)).' '.($p->meta_description ?? '').' '.($p->text_excerpt ?? ''))));
        }
        $vectors = $this->topics->tfidf($docs);

        // Group competitor pages into topics: longest pages first so the richest page names the group.
        $groups = [];
        foreach ($theirs->sortByDesc('word_count') as $p) {
            $v = $vectors['c'.$p->id];
            $best = null;
            $bestSim = 0.0;
            foreach ($groups as $gi => $g) {
                $sim = TopicExtractor::cosine($v, $g['vector']);
                if ($sim >= (float) $cfg['group_similarity'] && $sim > $bestSim) {
                    $best = $gi;
                    $bestSim = $sim;
                }
            }
            if ($best === null) {
                $groups[] = ['pages' => [$p], 'vectors' => [$v], 'vector' => $v];
            } else {
                $groups[$best]['pages'][] = $p;
                $groups[$best]['vectors'][] = $v;
                $groups[$best]['vector'] = TopicExtractor::sum($groups[$best]['vectors']);
            }
        }

        $keywords = Keyword::query()->where('project_id', $project->id)->where('current_impressions', '>', 0)->orderByDesc('current_impressions')->limit(3000)->get(['normalized', 'current_impressions']);
        $keywordStems = [];
        foreach ($keywords as $k) {
            $keywordStems[] = [array_flip($this->topics->words($k->normalized)), (int) $k->current_impressions];
        }
        $decliningSet = array_flip(array_map(fn ($u) => $this->urlKey($u), $decliningUrls));
        $context = IntentClassifier::contextFor($project);
        $threshold = (float) $cfg['gap_similarity_threshold'];
        $result = [];

        foreach ($groups as $g) {
            /** @var list<CompetitorPage> $pages */
            $pages = $g['pages'];
            $comps = array_values(array_unique(array_map(fn ($p) => $p->competitor_id, $pages)));
            sort($comps);
            if (count($comps) < 2 && count($pages) < (int) $cfg['single_competitor_min_pages']) {
                continue;
            }

            // Closest page of ours.
            $closest = null;
            $similarity = 0.0;
            foreach ($ours as $p) {
                $sim = TopicExtractor::cosine($g['vector'], $vectors['o'.$p->id]);
                if ($sim > $similarity) {
                    $similarity = $sim;
                    $closest = $p;
                }
            }

            $rep = $this->representative($pages, $vectors, $g['vector']);
            $topic = $this->cleanTitle((string) ($rep->title ?? '')) ?: $this->fallbackTopic($g['vector']);
            if ($topic === '') {
                continue;
            }
            $subtopics = $this->subtopics($pages, $closest !== null && $similarity >= $threshold ? ($ourWords['o'.$closest->id] ?? []) : []);

            $action = 'create_new';
            if ($closest !== null && $similarity >= $threshold) {
                $medianWords = $this->median(array_map(fn ($p) => $p->word_count, $pages));
                if (isset($decliningSet[$this->urlKey($closest->url)])) {
                    $action = 'refresh';
                } elseif ($medianWords > 0 && $closest->word_count < (float) $cfg['weak_page_ratio'] * $medianWords) {
                    $action = 'improve_existing';
                } elseif (count($subtopics) >= 2) {
                    $action = 'expand_subtopics';
                } else {
                    continue;   // our page covers this topic as well as the competitors' pages do
                }
            }

            $top = $this->topTerms($g['vector'], 6);
            $result[] = [
                'topic' => $topic, 'topic_hash' => sha1(implode(',', array_slice($this->sorted($this->topTerms($g['vector'], 3)), 0, 3))),
                'intent' => ($this->intents->classify($topic, $context))?->value, 'competitor_ids' => $comps, 'related_pages' => count($pages),
                'content_type' => $this->contentType($topic, $pages), 'action' => $action, 'similarity' => round($similarity, 3),
                'our_page' => $closest !== null && $similarity >= $threshold ? $closest->url : null,
                'title' => $topic, 'slug' => '/'.mb_substr(trim((string) preg_replace('/[^\p{L}\p{N}]+/u', '-', mb_strtolower($topic)), '-'), 0, 80),
                'missing' => $subtopics, 'terms' => $top, 'score' => $this->score($comps, count($pages), $top, $keywordStems, $action),
            ];
        }

        usort($result, fn ($a, $b) => [$b['score'], $a['topic_hash']] <=> [$a['score'], $b['topic_hash']]);

        return array_slice($result, 0, (int) $cfg['max_gaps']);
    }

    /** 0..100: 45% competitor coverage, 30% demand from the project's own search impressions (neutral when unknown), 25% ease of the action. */
    private function score(array $comps, int $pages, array $terms, array $keywordStems, string $action): int
    {
        $coverage = 0.6 * min(1.0, count($comps) / 2) + 0.4 * min(1.0, $pages / 4);
        if ($keywordStems === []) {
            $demand = 0.5;
        } else {
            $impressions = 0;
            $termSet = array_flip($terms);
            foreach ($keywordStems as [$words, $impr]) {
                $hits = count(array_intersect_key($words, $termSet));
                if ($hits >= 2 || ($hits === 1 && count($words) === 1)) {
                    $impressions += $impr;
                }
            }
            $demand = $impressions === 0 ? 0.3 : min(1.0, 0.4 + log10(1 + $impressions) / 6);
        }

        return (int) max(1, min(99, round(100 * (0.45 * $coverage + 0.30 * $demand + 0.25 * self::EASE[$action]))));
    }

    /** Rule-based content type from the title, the intent and the schema types the competitors use. */
    private function contentType(string $topic, array $pages): string
    {
        $t = mb_strtolower($topic);
        $schema = array_map('strtolower', array_merge(...array_map(fn ($p) => (array) $p->schema_types, $pages)));
        if (preg_match('/\b(vs|versus|compar\w*|alternatives?|best|top \d+|reviews?)\b/u', $t)) {
            return 'comparison';
        }
        if (in_array('faqpage', $schema, true) || preg_match('/\b(faq|questions|what is|why|can you|should i)\b|\?$/u', $t)) {
            return 'faq';
        }
        if (preg_match('/\b(how to|guide|complete|ultimate|tutorial|step|plan|beginners?|checklist|tips)\b/u', $t) || in_array('howto', $schema, true)) {
            return 'guide';
        }
        if (preg_match('/\b(buy|price|pricing|shop|deals?|discount|quote|book)\b/u', $t)) {
            return 'landing_page';
        }
        if (in_array('product', $schema, true) || in_array('itemlist', $schema, true) || preg_match('/\b(category|collection)\b/u', $t)) {
            return 'category_page';
        }

        return 'blog_post';
    }

    /** Subtopics = H2/H3 headings of the competitors' pages whose words our page does not cover; headings several pages share come first. @return list<string> */
    private function subtopics(array $pages, array $ourWords): array
    {
        $seen = [];
        foreach ($pages as $p) {
            foreach ((array) $p->headings as $h) {
                $level = (int) ($h['level'] ?? 0);
                $text = trim((string) ($h['text'] ?? ''));
                $lower = mb_strtolower($text);
                if ($level < 2 || $level > 3 || mb_strlen($text) < 4 || mb_strlen($text) > 90) {
                    continue;
                }
                foreach (self::BOILERPLATE as $b) {
                    if (str_contains($lower, $b)) {
                        continue 2;
                    }
                }
                $words = $this->topics->words($text);
                if ($words === []) {
                    continue;
                }
                $key = implode(' ', $this->sorted($words));
                $seen[$key] ??= ['text' => $text, 'words' => $words, 'count' => 0];
                $seen[$key]['count']++;
            }
        }
        uasort($seen, fn ($a, $b) => $b['count'] <=> $a['count']);
        $out = [];
        foreach ($seen as $s) {
            $covered = count(array_filter($s['words'], fn ($w) => isset($ourWords[$w])));
            if ($ourWords !== [] && $covered / count($s['words']) >= 0.5) {
                continue;
            }
            $out[] = $s['text'];
            if (count($out) >= (int) config('seo.competitors.max_subtopics')) {
                break;
            }
        }

        return $out;
    }

    /** @param list<CompetitorPage> $pages */
    private function representative(array $pages, array $vectors, array $centroid): CompetitorPage
    {
        $best = $pages[0];
        $bestSim = -1.0;
        foreach ($pages as $p) {
            $sim = TopicExtractor::cosine($vectors['c'.$p->id], $centroid);
            if ($sim > $bestSim) {
                $best = $p;
                $bestSim = $sim;
            }
        }

        return $best;
    }

    /** "Trail Shoe Grip Explained | TrailForge" -> "Trail Shoe Grip Explained". */
    private function cleanTitle(string $title): string
    {
        $parts = preg_split('/\s+[|\x{2013}\x{2014}\x{2022}]\s+|\s+-\s+/u', trim($title)) ?: [];
        $first = trim((string) ($parts[0] ?? ''));

        return mb_substr($first, 0, 120);
    }

    private function fallbackTopic(array $vector): string
    {
        return ucfirst(implode(' ', $this->topTerms($vector, 2)));
    }

    /** @return list<string> */
    private function topTerms(array $vector, int $n): array
    {
        $unigrams = array_filter($vector, fn ($w, $t) => ! str_contains((string) $t, ' '), ARRAY_FILTER_USE_BOTH);
        arsort($unigrams);

        return array_map('strval', array_slice(array_keys($unigrams), 0, $n));
    }

    /** @param list<string> $a @return list<string> */
    private function sorted(array $a): array
    {
        sort($a);

        return $a;
    }

    /** @param list<int|float> $v */
    private function median(array $v): float
    {
        sort($v);
        $n = count($v);

        return $n === 0 ? 0.0 : (float) ($n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2);
    }

    private function urlKey(string $url): string
    {
        return rtrim(mb_strtolower((string) preg_replace('#^https?://(www\.)?#i', '', $url)), '/');
    }
}
