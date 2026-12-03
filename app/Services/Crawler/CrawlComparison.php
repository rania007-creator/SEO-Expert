<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Enums\CrawlStatus;
use App\Models\Crawl;
use App\Models\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** What changed between a crawl and the completed crawl before it (guide M2.12): new, removed and changed pages. */
class CrawlComparison
{
    private const SAMPLE = 25;

    public function previous(Crawl $crawl): ?Crawl
    {
        return Crawl::query()
            ->where('project_id', $crawl->project_id)->where('id', '<', $crawl->id)
            ->where('status', CrawlStatus::Completed->value)->whereNull('archived_at')
            ->orderByDesc('id')->first();
    }

    /**
     * @return array{previous: Crawl, new: array{count: int, sample: Collection<int, Page>}, removed: array{count: int, sample: Collection<int, Page>}, changed: array{count: int, sample: Collection<int, Page>}}|null
     */
    public function compare(Crawl $crawl): ?array
    {
        $previous = $this->previous($crawl);
        if ($previous === null) {
            return null;
        }

        $new = $this->newPages($crawl, $previous);
        $removed = $this->newPages($previous, $crawl);
        $changed = Page::query()->from('pages as cur')
            ->join('pages as old', fn ($j) => $j->on('old.url_hash', '=', 'cur.url_hash')->where('old.crawl_id', $previous->id))
            ->where('cur.crawl_id', $crawl->id)->where('cur.blocked_by_robots', false)->where('old.blocked_by_robots', false)
            ->where(fn ($q) => $q
                ->whereRaw('NOT (cur.status_code <=> old.status_code)')
                ->orWhereRaw('NOT (cur.title <=> old.title)')
                ->orWhereRaw('NOT (cur.content_hash <=> old.content_hash)'))
            ->select('cur.*');

        return [
            'previous' => $previous,
            'new' => ['count' => (clone $new)->count(), 'sample' => $new->orderBy('url')->limit(self::SAMPLE)->get()],
            'removed' => ['count' => (clone $removed)->count(), 'sample' => $removed->orderBy('url')->limit(self::SAMPLE)->get()],
            'changed' => ['count' => (clone $changed)->count(), 'sample' => $changed->orderBy('cur.url')->limit(self::SAMPLE)->get()],
        ];
    }

    /** @return Builder<Page> pages of $in whose URL does not exist in $notIn */
    private function newPages(Crawl $in, Crawl $notIn): Builder
    {
        return Page::query()->where('crawl_id', $in->id)->where('blocked_by_robots', false)
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('pages as other')
                ->where('other.crawl_id', $notIn->id)->whereColumn('other.url_hash', 'pages.url_hash'));
    }
}
