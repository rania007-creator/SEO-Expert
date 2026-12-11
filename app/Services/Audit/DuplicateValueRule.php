<?php

declare(strict_types=1);

namespace App\Services\Audit;

use App\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Base of the rules that report pages sharing one value (title, meta description, content hash). Values are compared after
 * trimming and lower-casing; every page of a group is reported with its partners as evidence.
 */
abstract class DuplicateValueRule extends AbstractRule
{
    /** The pages column that must be unique. */
    abstract protected function column(): string;

    /** Evidence text for one page of a group. */
    abstract protected function describe(object $page, int $others): array;

    /** The pages the rule looks at. @return Builder<\App\Models\Page> */
    protected function candidates(CrawlContext $ctx): Builder
    {
        return $ctx->indexablePages();
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $column = $this->column();
        $key = "LOWER(TRIM(`$column`))";
        $samples = (int) config('seo.audit.evidence_samples');

        $duplicated = $this->candidates($ctx)->reorder()->whereRaw("TRIM(IFNULL(`$column`, '')) != ''")
            ->select(DB::raw("$key AS value_key"))->groupByRaw($key)->havingRaw('COUNT(*) > 1')->pluck('value_key');

        foreach ($duplicated->chunk(200) as $chunk) {
            $groups = $this->candidates($ctx)->reorder()->whereRaw("$key IN (".implode(',', array_fill(0, $chunk->count(), '?')).')', $chunk->values()->all())
                ->addSelect(DB::raw("$key AS value_key"))->orderBy('id')->get()->groupBy('value_key');

            foreach ($groups as $pages) {
                foreach ($pages as $page) {
                    /** @var Page $page */
                    $partners = $pages->where('id', '!=', $page->id)->take($samples)->pluck('url')->values()->all();
                    yield $this->forPage($page, $this->describe($page, $pages->count() - 1) + ['partners' => $partners, 'partner_count' => $pages->count() - 1]);
                }
            }
        }
    }
}
