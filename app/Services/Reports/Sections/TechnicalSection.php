<?php

declare(strict_types=1);

namespace App\Services\Reports\Sections;

use App\Enums\IssueGroup;
use App\Services\Reports\ReportContext;
use Illuminate\Support\Facades\DB;

class TechnicalSection extends AbstractSection
{
    public function key(): string
    {
        return 'technical';
    }

    public function label(): string
    {
        return __('Technical SEO');
    }

    public function build(ReportContext $ctx): array
    {
        $crawl = $ctx->crawl();
        $status = ['2xx' => 0, '3xx' => 0, '4xx' => 0, '5xx' => 0];
        if ($crawl !== null) {
            $rows = DB::table('pages')->where('crawl_id', $crawl->id)->whereNotNull('status_code')
                ->selectRaw('FLOOR(status_code / 100) AS c, COUNT(*) AS n')->groupBy('c')->pluck('n', 'c');
            foreach ($rows as $c => $n) {
                $key = ((int) $c).'xx';
                if (isset($status[$key])) {
                    $status[$key] = (int) $n;
                }
            }
        }

        return $this->issueRows($ctx, IssueGroup::Technical) + ['pages' => $crawl === null ? 0 : (int) $crawl->pages_crawled, 'status' => $status, 'crawled_on' => $crawl?->finished_at?->toDateString()];
    }
}
