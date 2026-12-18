<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Competitor;
use App\Models\CompetitorPage;
use App\Models\ContentGap;
use App\Models\ContentSuggestion;
use App\Models\Crawl;
use App\Models\Keyword;
use App\Models\Page;
use App\Models\Project;
use App\Services\Competitors\TopicExtractor;
use App\Services\Content\IntentClassifier;

/**
 * The Content Assistant (guide M8.7): a content brief (title, meta description, H1, outline, FAQs, internal links) for a keyword. The brief is
 * built from the project's own data: the keyword's search figures, its content gap and the missing subtopics, what competitors publish, the
 * target page and the site's real pages for internal links. The model writes it when available; otherwise a rule-based template built from the
 * same facts is returned and labelled as such. Always a suggestion: nothing is published.
 */
class ContentAssistant
{
    public const TYPE_LABELS = ['blog_post' => 'Blog post', 'guide' => 'Guide', 'landing_page' => 'Landing page', 'comparison' => 'Comparison', 'faq' => 'FAQ page'];

    public const TONE_LABELS = ['clear' => 'Clear and practical', 'friendly' => 'Friendly', 'expert' => 'Expert', 'concise' => 'Concise'];

    public const WORDS = ['short' => 800, 'medium' => 1500, 'long' => 2500];

    public function __construct(private AiGateway $gateway, private PromptBuilder $prompts, private ResponseValidator $validator, private TopicExtractor $topics, private IntentClassifier $intents) {}

    /**
     * @param  array{keyword: string, url?: string|null, type: string, tone: string, length: string}  $in
     * @return array<string, mixed> the brief as the page shows it (with `id`)
     */
    public function generate(Project $project, ?int $userId, array $in): array
    {
        $keyword = trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($in['keyword'])));
        $url = isset($in['url']) && trim((string) $in['url']) !== '' ? trim((string) $in['url']) : null;
        $ctx = $this->context($project, $keyword, $url);

        $brief = null;
        $notice = null;
        $source = 'template';
        if ($this->gateway->available($project)) {
            [$brief, $notice] = $this->askModel($project, $userId, $keyword, $in, $ctx);
            $source = $brief !== null ? 'ai' : 'template';
        } else {
            $notice = $this->gateway->client()->configured() ? __('AI is switched off for this project: a rule-based template was used.') : __('No AI provider is configured: a rule-based template was used.');
        }
        $brief ??= $this->template($keyword, $in, $ctx);
        $brief['links'] = array_slice($brief['links'] ?: array_map(fn ($l) => ['url' => $l['url'], 'title' => $l['title']], array_slice($ctx['links'], 0, 3)), 0, 4);

        $body = $brief + [
            'keyword' => $keyword, 'type' => $in['type'], 'type_label' => self::TYPE_LABELS[$in['type']], 'tone_label' => self::TONE_LABELS[$in['tone']], 'url' => $url ?? '',
            'words' => self::WORDS[$in['length']], 'source' => $source, 'notice' => $notice,
            'based_on' => array_values(array_filter([
                $ctx['gap'] !== null ? __('Content gap: :t', ['t' => $ctx['gap']['topic']]) : null,
                $ctx['competitor_titles'] !== [] ? __(':n competitor pages', ['n' => count($ctx['competitor_titles'])]) : null,
                $ctx['keyword_row'] !== null ? __('Your search figures for this keyword') : null,
                $ctx['links'] !== [] ? __(':n of your pages for internal links', ['n' => count($ctx['links'])]) : null,
            ])),
        ];
        $body['checks'] = $this->checks($body, $keyword, $ctx);
        $row = ContentSuggestion::create(['project_id' => $project->id, 'user_id' => $userId, 'type' => $in['type'], 'keyword' => mb_substr($keyword, 0, 120), 'page_url' => $url, 'tone' => $in['tone'], 'length' => $in['length'], 'source' => $source, 'body' => $body, 'status' => 'draft']);

        return ['id' => $row->id, 'status' => 'draft'] + $body;
    }

    /**
     * @param  array<string, mixed>  $in
     * @param  array<string, mixed>  $ctx
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function askModel(Project $project, ?int $userId, string $keyword, array $in, array $ctx): array
    {
        $facts = $ctx['facts'] + ['content_type' => $in['type'], 'tone' => $in['tone'], 'target_words' => self::WORDS[$in['length']], 'keyword' => $keyword];
        $limits = ['title_max_characters' => 60, 'meta_description_characters' => '70 to 160', 'outline_sections' => '4 to 8', 'faq_questions' => '4 to 6'];
        $errors = [];
        $attempts = max(0, (int) config('seo.ai.max_retries')) + 1;
        for ($i = 1; $i <= $attempts; $i++) {
            try {
                $response = $this->gateway->ask($project, $userId, 'content_brief', $this->prompts->contentBrief($project, $keyword, $facts, $limits, $errors));
            } catch (LlmException $e) {
                return [null, match ($e->kind) {
                    LlmException::BUDGET => __('The daily AI request limit was reached: a rule-based template was used.'),
                    LlmException::AUTH => __('The AI provider rejected the API key: a rule-based template was used.'),
                    default => __('The AI provider did not answer: a rule-based template was used.'),
                }];
            }
            $check = $this->validator->brief($this->validator->decode($response->text), $facts + ['limits' => $limits], $keyword, $ctx['links']);
            if ($check['errors'] === []) {
                return [$check['data'], null];
            }
            $errors = $check['errors'];
            $this->gateway->markInvalid(implode(' ', $errors));
        }

        return [null, __('The AI answer did not pass the checks: a rule-based template was used.')];
    }

    /**
     * @return array{facts: array<string, mixed>, gap: array<string, mixed>|null, keyword_row: array<string, mixed>|null, competitor_titles: list<string>, links: list<array{url: string, title: string}>, page: array<string, mixed>|null}
     */
    private function context(Project $project, string $keyword, ?string $url): array
    {
        $words = $this->topics->words($keyword, $project->language);
        $facts = [];
        $row = Keyword::query()->where('project_id', $project->id)->where('normalized', $keyword)->first();
        $kw = null;
        $intent = $this->intents->classify($keyword, IntentClassifier::contextFor($project));
        if ($row !== null && $row->current_impressions > 0) {
            $kw = ['position' => round((float) $row->current_position, 1), 'clicks' => $row->current_clicks, 'impressions' => $row->current_impressions];
            $facts['our_search_figures_28_days'] = $kw;
        }
        if ($intent !== null || $row?->intent) {
            $facts['search_intent'] = $row?->intent ?: $intent?->value;
        }

        $gap = null;
        if ($words !== []) {
            foreach (ContentGap::query()->where('project_id', $project->id)->where('status', '!=', 'dismissed')->orderByDesc('score')->limit(100)->get() as $g) {
                $gw = $this->topics->words($g->topic, $project->language);
                if ($gw !== [] && count(array_intersect($words, $gw)) >= min(count($words), count($gw)) * 0.67) {
                    $gap = ['topic' => $g->topic, 'action' => $g->action, 'missing' => array_slice((array) $g->missing, 0, 8), 'competitors' => count((array) $g->competitor_ids)];

                    break;
                }
            }
        }
        if ($gap !== null) {
            $facts['content_gap'] = ['topic' => $gap['topic'], 'recommended_action' => $gap['action'], 'competitors_covering_it' => $gap['competitors']];
            $facts['missing_subtopics'] = $gap['missing'];
        }

        $titles = [];
        $ids = Competitor::query()->where('project_id', $project->id)->where('status', 'active')->pluck('id');
        if ($words !== [] && $ids->isNotEmpty()) {
            foreach (CompetitorPage::query()->whereIn('competitor_id', $ids)->whereNotNull('title')->orderByDesc('word_count')->limit(300)->get() as $p) {
                $tw = $this->topics->words((string) $p->title.' '.implode(' ', array_column((array) $p->headings, 'text')), $project->language);
                if (count(array_intersect($words, $tw)) >= max(1, (int) ceil(count($words) * 0.67))) {
                    $titles[] = mb_substr((string) $p->title, 0, 120);
                    if (count($titles) >= 5) {
                        break;
                    }
                }
            }
        }
        if ($titles !== []) {
            $facts['competitor_page_titles'] = $titles;
        }

        $crawl = Crawl::query()->where('project_id', $project->id)->where('status', 'completed')->orderByDesc('finished_at')->orderByDesc('id')->first();
        $page = null;
        $links = [];
        if ($crawl !== null) {
            if ($url !== null) {
                $path = str_starts_with($url, '/') ? $url : (string) (parse_url($url, PHP_URL_PATH) ?: '/');
                $p = Page::query()->where('crawl_id', $crawl->id)->where(fn ($q) => $q->where('url', $url)->orWhere('url', 'like', '%'.addcslashes($path, '%_\\')))->first();
                if ($p !== null) {
                    $page = ['title' => $p->title, 'meta_description' => $p->meta_description, 'h1' => ((array) $p->h1)[0] ?? null, 'word_count' => $p->word_count];
                    $facts['target_page'] = ['url' => $p->url] + array_filter($page, fn ($v) => $v !== null && $v !== '');
                }
            }
            $links = $this->linkPool($crawl, $words, $url, $project->language);
            if ($links !== []) {
                $facts['link_candidates'] = array_map(fn ($l) => $l['url'].' | '.$l['title'], $links);
            }
        }
        $facts['project_domain'] = $project->domain;

        return ['facts' => $facts, 'gap' => $gap, 'keyword_row' => $kw, 'competitor_titles' => $titles, 'links' => $links, 'page' => $page];
    }

    /** @param list<string> $words @return list<array{url: string, title: string}> */
    private function linkPool(Crawl $crawl, array $words, ?string $exclude, ?string $lang): array
    {
        $scored = [];
        foreach (Page::query()->where('crawl_id', $crawl->id)->where('is_indexable', true)->where('status_code', 200)->orderByDesc('inbound_links')->limit(300)->get() as $p) {
            if ($exclude !== null && ($p->url === $exclude || str_ends_with($p->url, $exclude))) {
                continue;
            }
            $tw = $this->topics->words(trim((string) $p->title.' '.(((array) $p->h1)[0] ?? '').' '.str_replace(['-', '/', '_'], ' ', (string) parse_url($p->url, PHP_URL_PATH))), $lang);
            $score = count(array_intersect($words, $tw));
            $scored[] = [$score, $p->inbound_links, ['url' => $p->url, 'title' => mb_substr((string) ($p->title ?: $p->url), 0, 120)]];
        }
        usort($scored, fn ($a, $b) => [$b[0], $b[1]] <=> [$a[0], $a[1]]);
        $related = array_filter($scored, fn ($s) => $s[0] > 0);

        return array_map(fn ($s) => $s[2], array_slice($related !== [] ? array_values($related) : $scored, 0, 6));
    }

    /**
     * Rule-based brief from the same facts (no model). Subtopics from the content gap become sections; links are real pages of the site.
     *
     * @param  array<string, mixed>  $in
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    private function template(string $keyword, array $in, array $ctx): array
    {
        $K = mb_convert_case($keyword, MB_CASE_TITLE);
        $suffix = ['blog_post' => 'What You Need to Know', 'guide' => 'The Complete Guide', 'landing_page' => 'Shop and Compare', 'comparison' => 'Compared and Ranked', 'faq' => 'Your Questions Answered'][$in['type']];
        $short = ['blog_post' => 'Explained', 'guide' => 'Guide', 'landing_page' => 'Shop', 'comparison' => 'Compared', 'faq' => 'FAQ'][$in['type']];
        $title = mb_strlen($K.': '.$suffix) <= 60 ? $K.': '.$suffix : (mb_strlen($K.': '.$short) <= 60 ? $K.': '.$short : rtrim(mb_substr($K, 0, 59)).'…');
        $meta = 'A '.['clear' => 'clear, practical', 'friendly' => 'friendly', 'expert' => 'expert', 'concise' => 'short and direct'][$in['tone']].' look at '.$keyword.': what matters, common mistakes and what to do next.';
        $meta = mb_strlen($meta) < 120 ? $meta.' Updated for this year.' : $meta;
        $meta = mb_strlen($meta) > 155 ? rtrim(mb_substr($meta, 0, 152)).'…' : $meta;
        $outline = [['h2' => __('What :k means and who it is for', ['k' => $keyword]), 'points' => [__('Define the topic in two sentences'), __('Say who benefits and who does not')]]];
        foreach (array_slice((array) ($ctx['gap']['missing'] ?? []), 0, 4) as $sub) {
            $outline[] = ['h2' => mb_convert_case((string) $sub, MB_CASE_TITLE), 'points' => [__('Competitors cover this subtopic and your site does not yet: explain it with an example')]];
        }
        $outline[] = ['h2' => __('How to choose: the criteria that matter'), 'points' => [__('List 4–6 criteria in plain language'), __('Add a short table comparing options')]];
        if ($in['type'] === 'comparison') {
            $outline[] = ['h2' => __('Side-by-side comparison'), 'points' => [__('One row per option, same columns'), __('A clear winner for each use case')]];
        }
        $outline[] = ['h2' => __('Mistakes to avoid'), 'points' => [__('Three mistakes seen most often'), __('How to fix each one')]];
        $outline[] = ['h2' => __('Frequently asked questions'), 'points' => [__('Four questions with short answers; mark up with FAQ schema')]];

        return [
            'title' => $title, 'meta' => $meta, 'h1' => $K, 'outline' => $outline,
            'faqs' => [__('What is :k?', ['k' => $keyword]), __('How much does it cost to get started with :k?', ['k' => $keyword]), __('How long does :k take to show results?', ['k' => $keyword]), __('What is the biggest mistake with :k?', ['k' => $keyword])],
            'links' => [],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, mixed>  $ctx
     * @return list<array{ok: bool, text: string}>
     */
    private function checks(array $body, string $keyword, array $ctx): array
    {
        $kw = array_filter(preg_split('/\s+/u', $keyword) ?: []);
        $inTitle = $kw !== [] && collect($kw)->every(fn ($w) => str_contains(mb_strtolower($body['title']), $w));
        $checks = [
            ['ok' => mb_strlen($body['title']) <= 60, 'text' => __('Title is 60 characters or fewer').' ('.mb_strlen($body['title']).')'],
            ['ok' => mb_strlen($body['meta']) >= 70 && mb_strlen($body['meta']) <= 160, 'text' => __('Meta description is 70–160 characters').' ('.mb_strlen($body['meta']).')'],
            ['ok' => $inTitle, 'text' => __('Keyword appears in the title')],
        ];
        if ($ctx['links'] !== []) {
            $checks[] = ['ok' => count($body['links']) >= 2 || count($ctx['links']) < 2, 'text' => __('At least two internal links suggested')];
        }
        if ($ctx['gap'] !== null && $ctx['gap']['missing'] !== []) {
            $text = mb_strtolower(implode(' ', array_merge([$body['title']], array_column($body['outline'], 'h2'), array_merge(...array_column($body['outline'], 'points')))));
            $covered = count(array_filter($ctx['gap']['missing'], fn ($m) => str_contains($text, mb_strtolower((string) $m))));
            $checks[] = ['ok' => $covered > 0, 'text' => __('Covers :a of :b missing subtopics from the content gap', ['a' => $covered, 'b' => count($ctx['gap']['missing'])])];
        }

        return $checks;
    }
}
