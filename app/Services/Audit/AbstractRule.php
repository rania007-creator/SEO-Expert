<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Enums\IssueGroup;
use App\Enums\IssueSeverity;
use RuntimeException;

/** Reads group, severity, weight and scope from config('seo.rules.catalog') so they are tunable without code changes. */
abstract class AbstractRule implements Rule
{
    /** @return array{group: string, severity: string, weight: float, scope: string} */
    private function entry(): array
    {
        $entry = config('seo.rules.catalog.'.$this->code());
        if (! is_array($entry)) {
            throw new RuntimeException('Rule '.$this->code().' has no entry in config seo.rules.catalog.');
        }

        return $entry;
    }

    public function group(): IssueGroup
    {
        return IssueGroup::from($this->entry()['group']);
    }

    public function severity(): IssueSeverity
    {
        return IssueSeverity::from($this->entry()['severity']);
    }

    public function weight(): float
    {
        return (float) $this->entry()['weight'];
    }

    public function scope(): string
    {
        return $this->entry()['scope'];
    }

    public function actionHint(): string
    {
        return 'manual';
    }

    public function fallback(): array
    {
        return [
            'problem' => $this->explanation(),
            'why' => $this->whyItMatters(),
            'steps' => $this->howToFix(),
            'template' => Recommendations::template($this->code(), $this->title()),
        ];
    }

    /**
     * Issue for one page. $evidence gets the page URL added when missing.
     *
     * @param  array<string, mixed>  $evidence
     */
    protected function forPage(object $page, array $evidence = [], string $discriminator = '', ?IssueSeverity $severity = null): IssueData
    {
        return new IssueData((int) $page->id, (string) $page->url_hash, ['url' => $page->url] + $evidence, $discriminator, $severity);
    }

    /**
     * Issue for the whole site.
     *
     * @param  array<string, mixed>  $evidence
     */
    protected function forSite(array $evidence = [], string $discriminator = ''): IssueData
    {
        return new IssueData(null, '', $evidence, $discriminator);
    }

    /** Shortens untrusted text kept in evidence. */
    protected function clip(?string $text, int $max = 300): ?string
    {
        return $text === null ? null : mb_substr($text, 0, $max);
    }
}
