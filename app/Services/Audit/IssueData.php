<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\IssueSeverity;
use App\Models\Issue;

/** What a rule reports for one place: the engine turns it into an `issues` row. */
final class IssueData
{
    /**
     * @param  array<string, mixed>  $evidence  url, current, expected, details (+ rule specific keys)
     * @param  string  $pageUrlHash  url_hash of the page ('' for site-wide issues)
     * @param  string  $discriminator  tells apart several issues of one rule on one page
     */
    public function __construct(
        public readonly ?int $pageId,
        public readonly string $pageUrlHash,
        public readonly array $evidence,
        public readonly string $discriminator = '',
        public readonly ?IssueSeverity $severity = null,
    ) {}

    public function fingerprint(string $ruleCode): string
    {
        return Issue::fingerprint($ruleCode, $this->pageUrlHash, $this->discriminator);
    }
}
