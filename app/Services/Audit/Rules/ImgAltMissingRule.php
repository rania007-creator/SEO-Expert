<?php

declare(strict_types=1);

namespace App\Services\Audit\Rules;

use App\Services\Audit\AbstractRule;
use App\Services\Audit\CrawlContext;
use Illuminate\Support\Facades\DB;

class ImgAltMissingRule extends AbstractRule
{
    public function code(): string
    {
        return 'IMG_ALT_MISSING';
    }

    public function title(): string
    {
        return 'Images without alt text';
    }

    public function explanation(): string
    {
        return 'Some images have no alt attribute. (An empty alt="" is fine for decorative images and is not reported.)';
    }

    public function whyItMatters(): string
    {
        return 'Alt text describes an image to people who cannot see it and to search engines. Without it the image cannot appear in image search and the page is less accessible.';
    }

    public function howToFix(): array
    {
        return [
            'Add a short, descriptive alt attribute to every meaningful image.',
            'Use alt="" only for purely decorative images.',
        ];
    }

    public function actionHint(): string
    {
        return 'image_alt_update';
    }

    public function evaluate(CrawlContext $ctx): iterable
    {
        $samples = (int) config('seo.audit.evidence_samples');
        $rows = DB::table('page_images as i')->join('pages as p', 'p.id', '=', 'i.page_id')
            ->where('p.crawl_id', $ctx->crawl->id)->where('p.blocked_by_robots', false)->whereNull('i.alt')
            ->groupBy('p.id')->select('p.id', DB::raw('COUNT(*) AS missing'))->orderBy('p.id');

        foreach ($rows->cursor() as $row) {
            $page = $ctx->pages()->whereKey($row->id)->first();
            $sources = DB::table('page_images')->where('page_id', $row->id)->whereNull('alt')->orderBy('id')->limit($samples)->pluck('src')
                ->map(fn ($src) => $this->clip((string) $src, 200))->all();
            yield $this->forPage($page, [
                'current' => $row->missing.' image(s) without alt', 'expected' => 'an alt attribute on every meaningful image',
                'details' => $row->missing.' image(s) on this page have no alt attribute.', 'count' => (int) $row->missing, 'images' => $sources,
            ]);
        }
    }
}
