<?php

declare(strict_types=1);

namespace App\Services\Crawler;

use App\Models\Crawl;
use Illuminate\Support\Facades\DB;

/**
 * Post-processing after a crawl (guide M2.9): resolves link targets to pages, counts inbound/outbound links,
 * marks pages that are in the sitemap, finds orphans and compares the sitemap with what was crawled. The results
 * are stored as flags that Module 3 turns into issues.
 */
class LinkGraph
{
    public function process(Crawl $crawl): void
    {
        $id = $crawl->id;

        DB::transaction(function () use ($id, $crawl) {
            // 1. Link targets -> crawled pages (by normalized URL hash).
            DB::update(
                'UPDATE page_links pl JOIN pages p ON p.crawl_id = pl.crawl_id AND p.url_hash = pl.to_url_hash SET pl.to_page_id = p.id WHERE pl.crawl_id = ?',
                [$id],
            );

            // 2. Counters. Inbound counts distinct linking pages and ignores self-links.
            DB::update(
                'UPDATE pages p SET
                    inbound_links = (SELECT COUNT(DISTINCT pl.from_page_id) FROM page_links pl WHERE pl.to_page_id = p.id AND pl.is_internal = 1 AND pl.from_page_id <> p.id),
                    outbound_internal = (SELECT COUNT(*) FROM page_links pl WHERE pl.from_page_id = p.id AND pl.is_internal = 1),
                    outbound_external = (SELECT COUNT(*) FROM page_links pl WHERE pl.from_page_id = p.id AND pl.is_internal = 0)
                 WHERE p.crawl_id = ?',
                [$id],
            );

            // 3. Sitemap membership both ways.
            DB::update(
                'UPDATE pages p JOIN sitemap_entries se ON se.crawl_id = p.crawl_id AND se.url_hash = p.url_hash SET p.in_sitemap = 1 WHERE p.crawl_id = ?',
                [$id],
            );
            DB::update(
                'UPDATE sitemap_entries se LEFT JOIN pages p ON p.crawl_id = se.crawl_id AND p.url_hash = se.url_hash
                 SET se.page_id = p.id,
                     se.crawled = (p.id IS NOT NULL AND p.blocked_by_robots = 0),
                     se.has_error = (p.id IS NOT NULL AND p.blocked_by_robots = 0 AND (p.status_code IS NULL OR p.status_code >= 400))
                 WHERE se.crawl_id = ?',
                [$id],
            );

            // 4. Orphans: fetched OK, no inbound internal link (a redirect that points at the page counts as one),
            //    not the home page, and known from the sitemap or from an earlier crawl.
            $viaRedirect = $this->inboundViaRedirects($id);

            $previous = Crawl::query()
                ->where('project_id', $crawl->project_id)->where('id', '<', $id)
                ->where('status', 'completed')->orderByDesc('id')->value('id');

            // A LEFT JOIN (not a subquery: MySQL cannot update a table it also reads in a subquery).
            DB::update(
                'UPDATE pages p LEFT JOIN pages old ON old.crawl_id = ? AND old.url_hash = p.url_hash
                 SET p.is_orphan = 1
                 WHERE p.crawl_id = ? AND p.depth > 0 AND p.inbound_links = 0
                   AND p.status_code BETWEEN 200 AND 299
                   AND (p.in_sitemap = 1 OR old.id IS NOT NULL)',
                [$previous ?? 0, $id],
            );

            if ($viaRedirect !== []) {
                DB::table('pages')->where('crawl_id', $id)->whereIn('id', $viaRedirect)->update(['is_orphan' => false]);
            }
        });
    }

    /**
     * Pages that are the final target of a redirect which itself has inbound links.
     *
     * @return list<int>
     */
    private function inboundViaRedirects(int $crawlId): array
    {
        $targets = [];
        $redirects = DB::table('pages')
            ->where('crawl_id', $crawlId)->whereBetween('status_code', [300, 399])->whereNotNull('final_url')
            ->where('inbound_links', '>', 0)->get(['final_url']);

        foreach ($redirects as $redirect) {
            $normalized = UrlNormalizer::normalize($redirect->final_url);
            if ($normalized !== null) {
                $targets[] = UrlNormalizer::hash($normalized);
            }
        }

        if ($targets === []) {
            return [];
        }

        return DB::table('pages')->where('crawl_id', $crawlId)->whereIn('url_hash', array_unique($targets))->pluck('id')->map(fn ($v) => (int) $v)->all();
    }
}
