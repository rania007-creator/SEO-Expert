<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use Illuminate\Support\Facades\DB;

class ImgNoDimensionsRule extends AbstractRule
{
    public function code(): string
    {
        return 'IMG_NO_DIMENSIONS';
    }

    public function title(): string
    {
        return 'Images without width and height';
    }

    public function explanation(): string
    {
        return 'Some images do not declare their width and height.';
    }

    public function whyItMatters(): string
    {
        return 'Without dimensions the browser cannot reserve space, so the page jumps while it loads (layout shift) and feels slower.';
    }

    public function howToFix(): array
    {
        return [
            'Add width and height attributes to the <img> tags (the real size of the file is fine).',
            'Use CSS to scale the image responsively.',
        ];
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $rows = DB::table('page_images as i')->join('pages as p', 'p.id', '=', 'i.page_id')
            ->where('p.crawl_id', $ctx->crawl->id)->where('p.blocked_by_robots', false)
            ->where(fn ($q) => $q->whereNull('i.width')->orWhereNull('i.height'))
            ->groupBy('p.id')->select('p.id', DB::raw('COUNT(*) AS missing'))->orderBy('p.id');

        foreach ($rows->cursor() as $row) {
            $page = $ctx->pages()->whereKey($row->id)->first();
            yield $this->forPage($page, [
                'current' => $row->missing.' image(s) without size', 'expected' => 'width and height on every image',
                'details' => $row->missing.' image(s) on this page miss a width or height attribute.', 'count' => (int) $row->missing,
            ]);
        }
    }
}
