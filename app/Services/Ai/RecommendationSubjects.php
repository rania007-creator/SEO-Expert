<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\ActionType;
use App\Enums\IssueGroup;
use App\Enums\IssueSeverity;
use App\Models\ContentGap;
use App\Models\Crawl;
use App\Models\Issue;
use App\Models\KeywordGap;
use App\Models\Opportunity;
use App\Models\Project;
use App\Services\Audit\RuleRegistry;

/**
 * Turns the findings of the earlier modules into recommendation subjects: open audit issues (grouped by rule), open search opportunities,
 * keyword gaps and content gaps of ONE project. A subject carries the facts the model may use, the deterministic priority / impact / effort
 * (the model never sets these) and the rule-based fallback text. Nothing here is invented: every field comes from a stored finding.
 *
 * @phpstan-type Subject array{kind: string, hash: string, title: string, category: string, source: string, url: ?string, priority: string, impact: string, effort: string, score: int, facts: array<string, mixed>, allowed: list<string>, fallback: array{problem: string, why: string, steps: list<string>, evidence: list<string>}, ids: array<string, int|null>}
 */
final class RecommendationSubjects
{
    public function __construct(private RuleRegistry $rules) {}

    /** @return list<array<string, mixed>> best first */
    public function all(Project $project): array
    {
        $all = array_merge($this->issues($project), $this->opportunities($project), $this->keywordGaps($project), $this->contentGaps($project));
        usort($all, fn ($a, $b) => [$b['score'], $a['hash']] <=> [$a['score'], $b['hash']]);

        return $all;
    }

    public static function hash(string $kind, string $ref): string
    {
        return sha1($kind.'|'.$ref);
    }

    /** @return list<array<string, mixed>> */
    private function issues(Project $project): array
    {
        $crawl = Crawl::query()->where('project_id', $project->id)->where('status', 'completed')->orderByDesc('finished_at')->orderByDesc('id')->first();
        if ($crawl === null) {
            return [];
        }
        $out = [];
        $groups = Issue::query()->where('project_id', $project->id)->where('crawl_id', $crawl->id)->where('status', 'open')->get()->groupBy('rule_code');
        foreach ($groups as $code => $issues) {
            if (! $this->rules->has((string) $code)) {
                continue;
            }
            $rule = $this->rules->get((string) $code);
            $severity = $issues->map(fn (Issue $i) => $i->severity)->sortBy(fn (IssueSeverity $s) => array_search($s->value, ['critical', 'high', 'medium', 'low', 'info'], true))->first();
            $count = $issues->count();
            $examples = $issues->take(5)->map(function (Issue $i) {
                $ev = (array) $i->evidence;

                return trim(($ev['url'] ?? '(whole site)').' — '.($ev['details'] ?? (isset($ev['current']) ? 'now: '.(is_scalar($ev['current']) ? $ev['current'] : json_encode($ev['current'])) : '')), ' —');
            })->all();
            $firstUrl = (string) (((array) $issues->first()->evidence)['url'] ?? '');
            $fb = $rule->fallback();
            $action = in_array($rule->actionHint(), ActionType::values(), true) ? $rule->actionHint() : 'manual_task';
            $sev = $severity->value;
            $base = ['critical' => 90, 'high' => 75, 'medium' => 55, 'low' => 35, 'info' => 20][$sev];
            $group = $rule->group();
            $out[] = [
                'kind' => 'issue', 'hash' => self::hash('issue', (string) $code),
                'title' => $rule->title().($count > 1 ? ' on '.$count.' pages' : ''),
                'category' => match ($group) {
                    IssueGroup::Technical, IssueGroup::Performance => 'technical', IssueGroup::OnPage => 'onpage', IssueGroup::Content => 'content', default => 'links'
                },
                'source' => in_array($group, [IssueGroup::OnPage, IssueGroup::Content], true) ? 'onpage' : 'audit',
                'url' => $count === 1 && $firstUrl !== '' ? $firstUrl : null,
                'priority' => in_array($sev, ['critical', 'high'], true) ? 'high' : ($sev === 'medium' ? 'medium' : 'low'),
                'impact' => in_array($sev, ['critical', 'high'], true) ? 'high' : ($sev === 'medium' ? 'medium' : 'low'),
                'effort' => $this->effort($count, $action),
                'score' => min(100, $base + min(10, $count)),
                'facts' => ['rule_code' => (string) $code, 'rule_title' => $rule->title(), 'what_the_rule_checks' => $rule->explanation(), 'severity' => $sev, 'pages_affected' => $count, 'examples' => $examples],
                'allowed' => array_values(array_unique([$action, 'manual_task'])),
                'fallback' => [
                    'problem' => $fb['problem'].($count > 1 ? ' This affects '.$count.' pages.' : ''), 'why' => $fb['why'],
                    'steps' => array_merge($fb['steps'], [$fb['template']]),
                    'evidence' => array_merge([$count.' '.($count === 1 ? 'page' : 'pages').' affected (rule '.$code.', severity '.$sev.')'], array_slice($examples, 0, 3)),
                ],
                'ids' => ['issue_id' => (int) $issues->first()->id, 'page_id' => $issues->first()->page_id],
            ];
        }

        return $out;
    }

    private function effort(int $count, string $action): string
    {
        $e = $count <= 3 ? 1 : ($count <= 20 ? 2 : 3);
        if (in_array($action, ['content_update', 'page_delete', 'redirect_create'], true)) {
            $e++;
        }

        return $e <= 1 ? 'low' : ($e === 2 ? 'medium' : 'high');
    }

    /**
     * The subject of ONE source record (the "Create recommendation" buttons of Modules 6 and 7), whatever its rank: same builder, no top-N cut.
     * Null when the record is not open (a dismissed or planned item produces nothing).
     *
     * @return array<string, mixed>|null
     */
    public function forSource(Project $project, string $kind, int $id): ?array
    {
        $rows = match ($kind) {
            'opportunity' => $this->opportunities($project, $id),
            'keyword_gap' => $this->keywordGaps($project, $id),
            'content_gap' => $this->contentGaps($project, $id),
            default => [],
        };

        return $rows[0] ?? null;
    }

    /** @return list<array<string, mixed>> */
    private function opportunities(Project $project, ?int $only = null): array
    {
        $labels = ['quick_win' => 'Move up a page-two keyword', 'low_ctr' => 'Improve a low click-through rate', 'declining' => 'Stop a ranking decline', 'rising' => 'Support a rising keyword', 'cannibalization' => 'Fix pages competing for one keyword'];
        $effort = ['quick_win' => 'low', 'low_ctr' => 'low', 'rising' => 'low', 'declining' => 'medium', 'cannibalization' => 'medium'];
        $out = [];
        foreach (Opportunity::query()->where('project_id', $project->id)->where('status', 'open')->when($only !== null, fn ($q) => $q->whereKey($only))->orderByDesc('score')->limit($only !== null ? 1 : 30)->get() as $o) {
            $m = (array) $o->metrics;
            $scalars = [];
            foreach ($m as $k => $v) {
                if (is_scalar($v)) {
                    $scalars[(string) $k] = $v;
                }
            }
            $pri = $o->priority === 'critical' ? 'high' : $o->priority;
            $out[] = [
                'kind' => 'opportunity', 'hash' => self::hash('opportunity', $o->type.'|'.$o->subject_hash),
                'title' => ($labels[$o->type] ?? 'Search opportunity').': "'.mb_substr($o->query, 0, 80).'"',
                'category' => 'keywords', 'source' => 'search_console', 'url' => $o->url, 'priority' => in_array($pri, ['high', 'medium', 'low'], true) ? $pri : 'low',
                'impact' => $o->gain >= 100 ? 'high' : ($o->gain >= 20 ? 'medium' : 'low'), 'effort' => $effort[$o->type] ?? 'medium', 'score' => (int) $o->score,
                'facts' => ['opportunity_type' => $o->type, 'keyword' => $o->query, 'page' => $o->url, 'finding' => $o->evidence, 'estimated_extra_clicks_28_days' => $o->gain] + $scalars,
                'allowed' => ['meta_title_update', 'meta_description_update', 'internal_link_add', 'content_update', 'manual_task'],
                'fallback' => [
                    'problem' => $o->evidence, 'why' => 'Estimated gain: about '.$o->gain.' more clicks in 28 days if this works (a benchmark estimate, not a promise).',
                    'steps' => array_values(array_filter([(string) $o->action, 'Check the result in Search Console after a few weeks.'])),
                    'evidence' => array_values(array_filter(['Keyword: "'.$o->query.'"', $o->url ? 'Page: '.$o->url : null, 'Opportunity score '.$o->score.' of 100'])),
                ],
                'ids' => ['opportunity_id' => (int) $o->id],
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function keywordGaps(Project $project, ?int $only = null): array
    {
        $out = [];
        foreach (KeywordGap::query()->where('project_id', $project->id)->where('status', 'open')->when($only !== null, fn ($q) => $q->whereKey($only))->orderByDesc('score')->limit($only !== null ? 1 : 15)->get() as $g) {
            $n = count((array) $g->competitors);
            $ours = $g->our_position !== null ? 'you rank at position '.round((float) $g->our_position, 1) : 'you do not rank';
            $out[] = [
                'kind' => 'keyword_gap', 'hash' => self::hash('keyword_gap', $g->normalized),
                'title' => 'Compete for "'.mb_substr($g->keyword, 0, 80).'"', 'category' => 'keywords', 'source' => 'keyword_gap', 'url' => null,
                'priority' => $g->score >= 70 ? 'high' : ($g->score >= 45 ? 'medium' : 'low'), 'impact' => $g->score >= 70 ? 'high' : ($g->score >= 45 ? 'medium' : 'low'), 'effort' => 'high', 'score' => (int) $g->score,
                'facts' => ['keyword' => $g->keyword, 'competitors_ranking' => $n, 'our_position' => $g->our_position !== null ? round((float) $g->our_position, 1) : 'not ranking', 'search_volume' => $g->volume, 'difficulty' => $g->difficulty, 'intent' => $g->intent, 'cluster' => $g->cluster],
                'allowed' => ['content_update', 'manual_task'],
                'fallback' => [
                    'problem' => $n.' competitor'.($n === 1 ? '' : 's').' rank for "'.$g->keyword.'" and '.$ours.'.', 'why' => 'Keywords your competitors win are searches your customers already make.',
                    'steps' => ['Check whether a page on your site already targets "'.$g->keyword.'".', 'If not, plan a page that answers this search better than the competitors do.', 'Link to it from related pages.'],
                    'evidence' => ['Competitors ranking: '.$n, 'Your position: '.($g->our_position !== null ? round((float) $g->our_position, 1) : 'not ranking')],
                ],
                'ids' => ['keyword_gap_id' => (int) $g->id],
            ];
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function contentGaps(Project $project, ?int $only = null): array
    {
        $out = [];
        foreach (ContentGap::query()->where('project_id', $project->id)->where('status', 'open')->when($only !== null, fn ($q) => $q->whereKey($only))->orderByDesc('score')->limit($only !== null ? 1 : 15)->get() as $g) {
            $n = count((array) $g->competitor_ids);
            $missing = array_slice((array) $g->missing, 0, 8);
            $act = ['create_new' => 'Create a page about', 'improve_existing' => 'Improve your page on', 'expand_subtopics' => 'Cover more subtopics of', 'refresh' => 'Refresh your content on', 'supporting' => 'Add supporting content for'][$g->action] ?? 'Cover';
            $out[] = [
                'kind' => 'content_gap', 'hash' => self::hash('content_gap', $g->topic_hash),
                'title' => $act.' "'.mb_substr($g->topic, 0, 80).'"', 'category' => 'content', 'source' => 'content_gap', 'url' => $g->our_page,
                'priority' => $g->score >= 70 ? 'high' : ($g->score >= 45 ? 'medium' : 'low'), 'impact' => $g->score >= 70 ? 'high' : ($g->score >= 45 ? 'medium' : 'low'), 'effort' => $g->action === 'create_new' ? 'high' : 'medium', 'score' => (int) $g->score,
                'facts' => ['topic' => $g->topic, 'gap_action' => $g->action, 'competitors_covering_it' => $n, 'our_page' => $g->our_page ?: 'none', 'missing_subtopics' => $missing, 'suggested_content_type' => $g->content_type, 'intent' => $g->intent],
                'allowed' => ['content_update', 'manual_task'],
                'fallback' => [
                    'problem' => $n.' competitor'.($n === 1 ? '' : 's').' cover "'.$g->topic.'" and '.($g->our_page ? 'your page '.$g->our_page.' covers it only partly.' : 'you have no page about it.'),
                    'why' => 'Topics that several competitors cover are topics searchers expect to find on a site like yours.',
                    'steps' => array_merge($g->our_page ? ['Open '.$g->our_page.' and compare it with the competitor pages.'] : ['Create a '.str_replace('_', ' ', $g->content_type).' about "'.$g->topic.'".'], $missing !== [] ? ['Cover these subtopics: '.implode(', ', $missing).'.'] : [], ['Link to it from related pages.']),
                    'evidence' => array_values(array_filter(['Competitors covering the topic: '.$n, $missing !== [] ? 'Missing subtopics: '.implode(', ', $missing) : null, 'Gap score '.$g->score.' of 100'])),
                ],
                'ids' => ['content_gap_id' => (int) $g->id],
            ];
        }

        return $out;
    }
}
