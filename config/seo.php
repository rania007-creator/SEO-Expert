<?php

use App\Services\Audit\Rules\BlockedByRobotsRule;
use App\Services\Audit\Rules\BrokenInternalLinkRule;
use App\Services\Audit\Rules\CanonicalMissingRule;
use App\Services\Audit\Rules\CanonicalTargetBrokenRule;
use App\Services\Audit\Rules\CanonicalToOtherUrlRule;
use App\Services\Audit\Rules\DeepPageRule;
use App\Services\Audit\Rules\DuplicateUrlParamsRule;
use App\Services\Audit\Rules\Http4xxRule;
use App\Services\Audit\Rules\Http5xxRule;
use App\Services\Audit\Rules\HttpsNotUsedRule;
use App\Services\Audit\Rules\LargeHtmlRule;
use App\Services\Audit\Rules\MixedContentRule;
use App\Services\Audit\Rules\NoindexUnexpectedRule;
use App\Services\Audit\Rules\OrphanPageRule;
use App\Services\Audit\Rules\RedirectChainRule;
use App\Services\Audit\Rules\RedirectLoopRule;
use App\Services\Audit\Rules\RobotsTxtMissingRule;
use App\Services\Audit\Rules\SitemapMissingRule;
use App\Services\Audit\Rules\SitemapUrlErrorRule;
use App\Services\Audit\Rules\SlowResponseRule;
use App\Services\Audit\Rules\TooManyResourcesRule;

return [

    'crawler' => [
        'user_agent' => env('CRAWLER_USER_AGENT', 'SEOExpertBot/1.0'),
        'max_pages' => (int) env('CRAWLER_MAX_PAGES', 500),
        'max_depth' => (int) env('CRAWLER_MAX_DEPTH', 5),
        'delay_ms' => (int) env('CRAWLER_DELAY_MS', 500),
        'timeout' => (int) env('CRAWLER_TIMEOUT_SECONDS', 15),
        'max_redirects' => (int) env('CRAWLER_MAX_REDIRECTS', 5),
        'max_body_kb' => (int) env('CRAWLER_MAX_BODY_KB', 2048),
        'allow_private_hosts' => (bool) env('CRAWLER_ALLOW_PRIVATE_HOSTS', false),
        // CRAWLER_EXTRA_PORTS="8081,3000" adds ports (e.g. the local fixture site); the IP check stays separate.
        'allowed_ports' => array_values(array_unique(array_merge(
            [80, 443, 8080, 8443],
            array_map('intval', array_filter(array_map('trim', explode(',', (string) env('CRAWLER_EXTRA_PORTS', ''))))),
        ))),
        'tracking_params' => ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid', 'msclkid', 'mc_cid', 'mc_eid', 'ref'],
        'respect_robots' => true,
        'default_pages' => 100,
        'default_depth' => 3,
        'max_crawl_delay_ms' => 10000,
        'batch_size' => 25,
        'max_links_per_page' => 20000,
        'max_sitemap_entries' => 50000,
        'max_sitemaps' => 50,
        'sitemap_max_depth' => 3,
        'stale_after_minutes' => 120,
    ],

    'rules' => [
        'thresholds' => [
            'title_min' => 30, 'title_max' => 60,
            'meta_min' => 70, 'meta_max' => 160,
            'thin_words' => 300, 'deep_page_depth' => 4,
            'slow_ms' => 1500, 'large_html_kb' => 1024, 'max_h1' => 1,
            // Module 3
            'max_resources' => 100,          // scripts + stylesheets + images on one page
            'redirect_chain_min_hops' => 2,  // a chain starts at this many hops
            'noindex_linked_min' => 5,       // a noindex page with this many internal links is "heavily linked"
            'canonical_min_words' => 50,     // a page with at least this many words has "its own content"
        ],

        // Thresholds a project owner / SEO manager may override in the audit settings: key => [min, max, label, hint].
        'overridable' => [
            'title_min' => [10, 100, 'Minimum title length', 'characters'],
            'title_max' => [20, 200, 'Maximum title length', 'characters'],
            'meta_min' => [30, 200, 'Minimum meta description length', 'characters'],
            'meta_max' => [60, 400, 'Maximum meta description length', 'characters'],
            'thin_words' => [50, 2000, 'Thin content limit', 'words'],
            'deep_page_depth' => [1, 10, 'Deep page depth', 'clicks from the home page'],
            'slow_ms' => [200, 10000, 'Slow response limit', 'milliseconds'],
            'large_html_kb' => [100, 10240, 'Large HTML limit', 'kilobytes'],
        ],

        // Rules the engine runs, in order. A new rule is added by listing its class here (see docs/ARCHITECTURE.md).
        'registry' => [
            Http5xxRule::class,
            Http4xxRule::class,
            BrokenInternalLinkRule::class,
            RedirectChainRule::class,
            RedirectLoopRule::class,
            NoindexUnexpectedRule::class,
            BlockedByRobotsRule::class,
            CanonicalMissingRule::class,
            CanonicalToOtherUrlRule::class,
            CanonicalTargetBrokenRule::class,
            HttpsNotUsedRule::class,
            MixedContentRule::class,
            OrphanPageRule::class,
            DeepPageRule::class,
            SitemapMissingRule::class,
            SitemapUrlErrorRule::class,
            RobotsTxtMissingRule::class,
            DuplicateUrlParamsRule::class,
            SlowResponseRule::class,
            LargeHtmlRule::class,
            TooManyResourcesRule::class,
        ],

        // code => group, severity, weight, scope (page | site). Weight = fraction of the group score lost when
        // every page is affected (guide section 6.4).
        'catalog' => [
            'HTTP_5XX' => ['group' => 'technical', 'severity' => 'critical', 'weight' => 0.60, 'scope' => 'page'],
            'HTTP_4XX' => ['group' => 'technical', 'severity' => 'high', 'weight' => 0.50, 'scope' => 'page'],
            'BROKEN_INTERNAL_LINK' => ['group' => 'technical', 'severity' => 'high', 'weight' => 0.35, 'scope' => 'page'],
            'REDIRECT_LOOP' => ['group' => 'technical', 'severity' => 'critical', 'weight' => 0.50, 'scope' => 'page'],
            'REDIRECT_CHAIN' => ['group' => 'technical', 'severity' => 'medium', 'weight' => 0.25, 'scope' => 'page'],
            'NOINDEX_UNEXPECTED' => ['group' => 'technical', 'severity' => 'high', 'weight' => 0.50, 'scope' => 'page'],
            'BLOCKED_BY_ROBOTS_UNEXPECTED' => ['group' => 'technical', 'severity' => 'high', 'weight' => 0.45, 'scope' => 'page'],
            'CANONICAL_MISSING' => ['group' => 'technical', 'severity' => 'low', 'weight' => 0.10, 'scope' => 'page'],
            'CANONICAL_TO_OTHER_URL' => ['group' => 'technical', 'severity' => 'medium', 'weight' => 0.30, 'scope' => 'page'],
            'CANONICAL_TARGET_BROKEN' => ['group' => 'technical', 'severity' => 'high', 'weight' => 0.40, 'scope' => 'page'],
            'HTTPS_NOT_USED' => ['group' => 'technical', 'severity' => 'critical', 'weight' => 0.60, 'scope' => 'site'],
            'MIXED_CONTENT' => ['group' => 'technical', 'severity' => 'medium', 'weight' => 0.30, 'scope' => 'page'],
            'ORPHAN_PAGE' => ['group' => 'technical', 'severity' => 'medium', 'weight' => 0.20, 'scope' => 'page'],
            'DEEP_PAGE' => ['group' => 'technical', 'severity' => 'low', 'weight' => 0.08, 'scope' => 'page'],
            'SITEMAP_MISSING' => ['group' => 'technical', 'severity' => 'medium', 'weight' => 0.15, 'scope' => 'site'],
            'SITEMAP_URL_ERROR' => ['group' => 'technical', 'severity' => 'medium', 'weight' => 0.20, 'scope' => 'page'],
            'ROBOTS_TXT_MISSING' => ['group' => 'technical', 'severity' => 'low', 'weight' => 0.05, 'scope' => 'site'],
            'DUPLICATE_URL_PARAMS' => ['group' => 'technical', 'severity' => 'low', 'weight' => 0.10, 'scope' => 'page'],
            'SLOW_RESPONSE' => ['group' => 'performance', 'severity' => 'medium', 'weight' => 0.30, 'scope' => 'page'],
            'LARGE_HTML' => ['group' => 'performance', 'severity' => 'low', 'weight' => 0.10, 'scope' => 'page'],
            'TOO_MANY_RESOURCES' => ['group' => 'performance', 'severity' => 'low', 'weight' => 0.10, 'scope' => 'page'],
        ],
    ],

    'audit' => [
        'batch_size' => 500,            // issues inserted per query
        'evidence_samples' => 10,       // linking pages etc. listed in one issue's evidence
        'max_canonical_probes' => 25,   // canonical targets that were not crawled and are requested once
        // Optional Google PageSpeed Insights (Core Web Vitals). Off unless a key is configured.
        'pagespeed' => [
            'key' => env('PAGESPEED_API_KEY'),
            'max_pages' => 5,
            'strategy' => 'mobile',
        ],
    ],

    'score' => [
        'group_weights' => [
            'technical' => 0.30, 'on_page' => 0.25, 'content' => 0.20, 'performance' => 0.15, 'authority' => 0.10,
        ],
        'severity_base' => ['critical' => 90, 'high' => 70, 'medium' => 45, 'low' => 20, 'info' => 5],
    ],

    'opportunity' => [
        'benchmark_ctr' => [1 => 0.28, 2 => 0.15, 3 => 0.11, 4 => 0.08, 5 => 0.065, 6 => 0.05, 7 => 0.04, 8 => 0.033, 9 => 0.028, 10 => 0.025],
        'benchmark_ctr_beyond' => 0.01,
        'gain_cap' => 1000,
        'ease' => ['easy' => 1.0, 'medium' => 0.6, 'hard' => 0.3],
    ],

    'priority' => [
        'high_min' => 70,
        'medium_min' => 40,
    ],

    'keywords' => [
        'quick_win_min_position' => 4, 'quick_win_max_position' => 15,
        'min_impressions' => 50, 'low_ctr_ratio' => 0.5,
        'decline_pct' => 20, 'rising_pct' => 20,
        'cannibalization_min_pages' => 2, 'cannibalization_min_impressions' => 30,
    ],

    'ai' => [
        'max_retries' => (int) env('LLM_MAX_RETRIES', 2),
        'max_prompt_chars' => 12000,
        'temperature' => 0.2,
    ],

    'actions' => [
        'risk' => [
            'meta_title_update' => 'low', 'meta_description_update' => 'low', 'image_alt_update' => 'low',
            'internal_link_add' => 'low', 'heading_update' => 'low',
            'canonical_update' => 'high', 'redirect_create' => 'high', 'url_slug_change' => 'high',
            'page_delete' => 'high', 'content_update' => 'high',
            'manual_task' => 'low',
        ],
        'max_attempts' => 3,
        'backoff' => [60, 300, 900],
        'stale_check' => true,
    ],

    'alerts' => [
        'traffic_drop_pct' => 30, 'baseline_weeks' => 4, 'min_clicks_for_alert' => 50,
        'ranking_change_positions' => 5, 'grouping_window_minutes' => 60,
    ],

    'reports' => [
        'sections' => ['summary', 'health', 'issues', 'search', 'keywords', 'competitors', 'actions', 'recommendations'],
        'retention_days' => 365,
    ],

    'sync' => ['overlap_days' => 3, 'backfill_days' => 90],

    'limits' => [
        'plans' => [
            'free' => ['projects' => 1, 'max_pages' => 100, 'members' => 1],
            'starter' => ['projects' => 3, 'max_pages' => 500, 'members' => 3],
            'professional' => ['projects' => 10, 'max_pages' => 5000, 'members' => 10],
            'agency' => ['projects' => 50, 'max_pages' => 50000, 'members' => 50],
        ],
    ],

    'retention' => ['crawl_archive_days' => 180],

    // Read by SuperAdminSeeder through config so it still works after `php artisan config:cache`.
    'admin' => [
        'email' => env('ADMIN_EMAIL'),
        'password' => env('ADMIN_PASSWORD'),
    ],

];
