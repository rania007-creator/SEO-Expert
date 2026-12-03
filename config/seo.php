<?php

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
        ],
        // Rule catalog (code => group, severity, weight, scope) is filled in Modules 3-4.
        'catalog' => [],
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
