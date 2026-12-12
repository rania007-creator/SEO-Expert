<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\IssueGroup;
use App\Enums\IssueSeverity;

/**
 * One audit rule. Rules read the crawl through CrawlContext (cursor based, memory safe) and report IssueData.
 * To add a rule: create a class, add it to config('seo.rules.registry') and its settings to config('seo.rules.catalog').
 */
interface Rule
{
    /** Stable code stored in `issues.rule_code`, e.g. HTTP_4XX. */
    public function code(): string;

    public function group(): IssueGroup;

    /** 'page' (one issue per affected page) or 'site' (one issue for the whole site). */
    public function scope(): string;

    public function severity(): IssueSeverity;

    /** Fraction of the group score lost when every page is affected. */
    public function weight(): float;

    public function title(): string;

    /** Plain-language "what is this?". */
    public function explanation(): string;

    public function whyItMatters(): string;

    /** @return list<string> */
    public function howToFix(): array;

    /** Suggested kind of action (used by Modules 8-9), e.g. manual, redirect_create. */
    public function actionHint(): string;

    /**
     * Rule-based recommendation used when no AI assistant is available (and shown in the audit UI): the problem, why it
     * matters, the steps to fix it and a template for the fix, e.g. "Write a unique 120-155 character description that
     * summarizes <page topic>".
     *
     * @return array{problem: string, why: string, steps: list<string>, template: string}
     */
    public function fallback(): array;

    /** @return iterable<IssueData> */
    public function evaluate(CrawlContext $ctx): iterable;
}
