<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Google\MetricNormalizer;
use App\Services\Keywords\RefreshKeywordsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Local demo only: fills `search_metrics` of ONE project with deterministic SYNTHETIC Search Console rows (90 days) so the Module 6 pages can be tried
 * without a Google account, then runs the Module 6 pipeline. Refuses production and any project that already has search data or a Google connection,
 * so demo numbers can never mix with real ones.
 */
class DemoSeedSearchData extends Command
{
    protected $signature = 'demo:seed-search-data {project : Project id}';

    protected $description = 'Insert synthetic Search Console data for one empty project (local demo only)';

    /** [query, page path, 28d clicks target, impressions, position, trend % (clicks), second page path or null] */
    private const SEED = [
        ['running shoes for flat feet', '/guides/running-shoes-flat-feet', 412, 6100, 4.2, 12, null],
        ['best trail running shoes', '/blog/best-trail-running-shoes', 365, 9800, 6.8, 22, null],
        ['brand discount code', '/offers', 340, 1900, 1.3, 2, null],
        ['how to choose running shoes', '/guides/choose-running-shoes', 288, 7400, 7.9, -6, '/blog/running-shoes-tips'],
        ['waterproof hiking boots', '/category/hiking-boots', 251, 8800, 9.4, 31, null],
        ['buy running shoes online', '/category/running-shoes', 233, 5200, 5.1, -4, null],
        ['marathon training plan beginners', '/blog/marathon-training-plan', 214, 12100, 11.6, 9, null],
        ['cushioned running shoes', '/category/cushioned-shoes', 198, 4700, 6.2, -34, '/blog/cushioned-shoes-guide'],
        ['trail vs road running shoes', '/blog/trail-vs-road', 161, 6600, 8.7, 18, null],
        ['lightweight hiking backpack', '/category/backpacks', 137, 7100, 12.4, 27, null],
        ['how long do running shoes last', '/blog/how-long-running-shoes-last', 126, 9300, 8.1, -28, null],
        ['carbon plate running shoes', '/blog/carbon-plate-shoes', 118, 5400, 10.2, 35, null],
        ['zero drop shoes', '/category/zero-drop', 109, 6100, 13.5, 4, null],
        ['örtliche laufschuhe kaufen', '/de/laufschuhe', 96, 1500, 6.9, 7, null],
        ['running shoe size guide', '/guides/shoe-size', 77, 3300, 6.4, -32, null],
        ['stability running shoes', '/category/stability-shoes', 66, 4100, 11.1, 8, null],
        ['how to lace running shoes', '/blog/how-to-lace-running-shoes', 54, 7600, 15.8, 38, null],
        ['kids running shoes', '/category/kids', 41, 3700, 17.4, 3, null],
        ['half marathon pace calculator', '/tools/pace-calculator', 24, 6200, 19.6, 6, null],
        ['best socks for blisters', '/blog/socks-for-blisters', 33, 2600, 9.1, -38, '/category/running-socks'],
    ];

    public function handle(RefreshKeywordsService $pipeline): int
    {
        if (app()->environment('production')) {
            $this->error('Refusing to create demo data in production.');

            return self::FAILURE;
        }
        $project = Project::query()->find((int) $this->argument('project'));
        if ($project === null) {
            $this->error('Project not found.');

            return self::FAILURE;
        }
        if (DB::table('search_metrics')->where('project_id', $project->id)->exists() || DB::table('integrations')->where('project_id', $project->id)->where('provider', 'google_search_console')->exists()) {
            $this->error('This project already has search data or a Google connection; demo data is only added to empty projects.');

            return self::FAILURE;
        }

        $end = now('UTC')->subDays((int) config('seo.sync.lag_days'))->startOfDay();
        $base = rtrim($project->base_url, '/');
        $now = now()->toDateTimeString();
        $rows = 0;
        mt_srand(606);
        $batch = [];
        foreach (self::SEED as [$query, $path, $clicks28, $impr28, $position, $trend, $second]) {
            for ($d = 89; $d >= 0; $d--) {
                $t = 1 - $d / 89;                                         // 0 oldest .. 1 newest
                $factor = $d < 28 ? 1.0 : ($d < 56 ? 1 / (1 + $trend / 100) : 0.9);
                $pages = $second === null ? [[$path, 1.0, 0.0]] : [[$path, 0.55, 0.0], [$second, 0.45, 1.4]];
                foreach ($pages as [$p, $share, $offset]) {
                    $impr = (int) round($impr28 / 28 * $factor * $share * (0.85 + mt_rand(0, 30) / 100));
                    $click = (int) round($clicks28 / 28 * $factor * $share * (0.8 + mt_rand(0, 40) / 100));
                    if ($impr < 1) {
                        continue;
                    }
                    $pos = max(1.0, $position + $offset + (-$trend / 100) * 4 * (0.5 - $t) + mt_rand(-30, 30) / 100);
                    $q = MetricNormalizer::query($query);
                    $url = MetricNormalizer::pageUrl($base.$p);
                    $batch[] = ['project_id' => $project->id, 'date' => $end->copy()->subDays($d)->toDateString(), 'query' => $q, 'query_hash' => sha1($q), 'page_url' => $url, 'page_hash' => sha1($url),
                        'country' => 'USA', 'device' => 'mobile', 'search_appearance' => '', 'clicks' => min($click, $impr), 'impressions' => $impr, 'ctr' => min($click, $impr) / $impr, 'position' => round($pos, 2), 'created_at' => $now, 'updated_at' => $now];
                    $rows++;
                    if (count($batch) >= 1000) {
                        DB::table('search_metrics')->insert($batch);
                        $batch = [];
                    }
                }
            }
        }
        if ($batch !== []) {
            DB::table('search_metrics')->insert($batch);
        }
        $result = $pipeline->run($project);
        $this->info("Inserted {$rows} synthetic Search Console rows. Keywords: {$result['created']} created, opportunities: {$result['opportunities']}.");
        $this->warn('These numbers are synthetic demo data, not from Google.');

        return self::SUCCESS;
    }
}
