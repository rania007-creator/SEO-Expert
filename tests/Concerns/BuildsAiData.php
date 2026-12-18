<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Crawl;
use App\Models\Issue;
use App\Models\Page;
use App\Models\Project;
use App\Services\Ai\FakeLlmClient;
use App\Services\Ai\LlmRequest;

/** Findings of the earlier modules, written straight to the database, for the Module 8 tests. */
trait BuildsAiData
{
    use BuildsCompetitorData;

    protected function llm(): FakeLlmClient
    {
        return app(FakeLlmClient::class);
    }

    /** An open issue of $rule on $page (or site-wide) in $crawl. */
    protected function addIssue(Crawl $crawl, string $rule, ?Page $page = null, string $severity = 'medium', string $group = 'on_page', array $evidence = []): Issue
    {
        return Issue::create([
            'crawl_id' => $crawl->id, 'project_id' => $crawl->project_id, 'page_id' => $page?->id, 'rule_code' => $rule, 'group' => $group, 'severity' => $severity,
            'evidence' => ($page ? ['url' => $page->url] : []) + $evidence, 'status' => 'open', 'fingerprint' => sha1($rule.($page?->url ?? 'site').random_int(1, 1_000_000)),
            'first_seen_at' => now(), 'last_seen_at' => now(),
        ]);
    }

    /** A project with a completed crawl, two pages and two open META_MISSING issues. @return array{0: Project, 1: Crawl} */
    protected function projectWithIssues(string $domain = 'example-shop.com'): array
    {
        $project = $domain === 'example-shop.com' ? $this->newProject() : $this->createProject(attributes: ['domain' => $domain, 'base_url' => 'https://'.$domain]);
        $crawl = $this->completedCrawl($project);
        $a = $this->addPage($crawl, '/products/a', ['title' => 'Product A', 'is_indexable' => true, 'status_code' => 200]);
        $b = $this->addPage($crawl, '/products/b', ['title' => 'Product B', 'is_indexable' => true, 'status_code' => 200]);
        $this->addIssue($crawl, 'META_MISSING', $a, 'medium', 'on_page', ['current' => 'no description']);
        $this->addIssue($crawl, 'META_MISSING', $b, 'medium', 'on_page', ['current' => 'no description']);

        return [$project, $crawl];
    }

    /** A recommendation answer that passes validation for a META_MISSING subject (its facts contain "META_MISSING" and 2 pages). @return array<string, mixed> */
    protected function goodReply(array $override = []): array
    {
        return $override + [
            'problem' => 'Two product pages have no meta description.', 'evidence' => [['type' => 'rule', 'ref' => 'rule_code', 'value' => 'META_MISSING'], ['type' => 'metric', 'ref' => 'pages_affected', 'value' => 2]],
            'impact' => 'A written description makes your result more attractive in search.', 'recommendation' => 'Write a unique description for each page.', 'steps' => ['Open the page in your editor.', 'Write a description.'],
            'risk' => 'low', 'automation_level' => 'assisted', 'priority' => 'low', 'difficulty' => 'easy', 'confidence' => 0.9, 'action_type' => 'meta_description_update', 'suggested_value' => null, 'search_intent' => null,
        ];
    }

    /** A valid answer for whatever subject is asked: quotes the rule code found in the prompt facts. */
    protected function adaptiveReply(LlmRequest $r): array
    {
        preg_match('/rule_code: (\w+)/', $r->user, $m);

        return $this->goodReply(['evidence' => [['type' => 'rule', 'ref' => 'rule_code', 'value' => $m[1] ?? 'x']], 'action_type' => null]);
    }
}
