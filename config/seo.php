<?php

use App\Services\Audit\Rules\BlockedByRobotsRule;
use App\Services\Audit\Rules\BrokenInternalLinkRule;
use App\Services\Audit\Rules\CanonicalMissingRule;
use App\Services\Audit\Rules\CanonicalTargetBrokenRule;
use App\Services\Audit\Rules\CanonicalToOtherUrlRule;
use App\Services\Audit\Rules\DeepPageRule;
use App\Services\Audit\Rules\DuplicateContentRule;
use App\Services\Audit\Rules\DuplicateUrlParamsRule;
use App\Services\Audit\Rules\H1MissingRule;
use App\Services\Audit\Rules\H1MultipleRule;
use App\Services\Audit\Rules\HeadingSkipRule;
use App\Services\Audit\Rules\Http4xxRule;
use App\Services\Audit\Rules\Http5xxRule;
use App\Services\Audit\Rules\HttpsNotUsedRule;
use App\Services\Audit\Rules\ImgAltMissingRule;
use App\Services\Audit\Rules\ImgNoDimensionsRule;
use App\Services\Audit\Rules\LargeHtmlRule;
use App\Services\Audit\Rules\LowInternalLinksRule;
use App\Services\Audit\Rules\LowReadabilityRule;
use App\Services\Audit\Rules\MetaDuplicateRule;
use App\Services\Audit\Rules\MetaMissingRule;
use App\Services\Audit\Rules\MetaTooLongRule;
use App\Services\Audit\Rules\MetaTooShortRule;
use App\Services\Audit\Rules\MixedContentRule;
use App\Services\Audit\Rules\NearDuplicateContentRule;
use App\Services\Audit\Rules\NoindexUnexpectedRule;
use App\Services\Audit\Rules\OrphanPageRule;
use App\Services\Audit\Rules\RedirectChainRule;
use App\Services\Audit\Rules\RedirectLoopRule;
use App\Services\Audit\Rules\RobotsTxtMissingRule;
use App\Services\Audit\Rules\SchemaMissingRule;
use App\Services\Audit\Rules\SitemapMissingRule;
use App\Services\Audit\Rules\SitemapUrlErrorRule;
use App\Services\Audit\Rules\SlowResponseRule;
use App\Services\Audit\Rules\TargetKeywordMissingInH1Rule;
use App\Services\Audit\Rules\TargetKeywordMissingInTitleRule;
use App\Services\Audit\Rules\ThinContentRule;
use App\Services\Audit\Rules\TitleDuplicateRule;
use App\Services\Audit\Rules\TitleMissingRule;
use App\Services\Audit\Rules\TitleTooLongRule;
use App\Services\Audit\Rules\TitleTooShortRule;
use App\Services\Audit\Rules\TooManyResourcesRule;
use App\Services\Audit\Rules\ViewportMissingRule;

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
            // Module 4
            'low_inbound_links' => 2,        // an indexable page with fewer internal links pointing to it (but at least one) is weakly linked
            'near_duplicate_similarity' => 0.85, // shingle Jaccard similarity from which two pages count as near duplicates
            'min_readability' => 30,         // Flesch Reading Ease below this is "very difficult" (English pages only)
            'min_words_for_readability' => 100,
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
            // Module 4: on-page and content
            TitleMissingRule::class,
            TitleDuplicateRule::class,
            TitleTooShortRule::class,
            TitleTooLongRule::class,
            MetaMissingRule::class,
            MetaDuplicateRule::class,
            MetaTooShortRule::class,
            MetaTooLongRule::class,
            H1MissingRule::class,
            H1MultipleRule::class,
            HeadingSkipRule::class,
            ImgAltMissingRule::class,
            ImgNoDimensionsRule::class,
            SchemaMissingRule::class,
            ViewportMissingRule::class,
            LowInternalLinksRule::class,
            TargetKeywordMissingInTitleRule::class,
            TargetKeywordMissingInH1Rule::class,
            ThinContentRule::class,
            DuplicateContentRule::class,
            NearDuplicateContentRule::class,
            LowReadabilityRule::class,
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
            // Module 4: on-page and content
            'TITLE_MISSING' => ['group' => 'on_page', 'severity' => 'high', 'weight' => 0.35, 'scope' => 'page'],
            'TITLE_DUPLICATE' => ['group' => 'on_page', 'severity' => 'medium', 'weight' => 0.20, 'scope' => 'page'],
            'TITLE_TOO_SHORT' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.08, 'scope' => 'page'],
            'TITLE_TOO_LONG' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.08, 'scope' => 'page'],
            'META_MISSING' => ['group' => 'on_page', 'severity' => 'medium', 'weight' => 0.15, 'scope' => 'page'],
            'META_DUPLICATE' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.10, 'scope' => 'page'],
            'META_TOO_SHORT' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.05, 'scope' => 'page'],
            'META_TOO_LONG' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.05, 'scope' => 'page'],
            'H1_MISSING' => ['group' => 'on_page', 'severity' => 'medium', 'weight' => 0.20, 'scope' => 'page'],
            'H1_MULTIPLE' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.08, 'scope' => 'page'],
            'HEADING_SKIP' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.06, 'scope' => 'page'],
            'IMG_ALT_MISSING' => ['group' => 'on_page', 'severity' => 'medium', 'weight' => 0.15, 'scope' => 'page'],
            'IMG_NO_DIMENSIONS' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.04, 'scope' => 'page'],
            'SCHEMA_MISSING' => ['group' => 'on_page', 'severity' => 'info', 'weight' => 0.00, 'scope' => 'page'],
            'VIEWPORT_MISSING' => ['group' => 'on_page', 'severity' => 'medium', 'weight' => 0.20, 'scope' => 'page'],
            'LOW_INTERNAL_LINKS' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.08, 'scope' => 'page'],
            'TARGET_KEYWORD_MISSING_IN_TITLE' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.06, 'scope' => 'page'],
            'TARGET_KEYWORD_MISSING_IN_H1' => ['group' => 'on_page', 'severity' => 'low', 'weight' => 0.05, 'scope' => 'page'],
            'THIN_CONTENT' => ['group' => 'content', 'severity' => 'medium', 'weight' => 0.25, 'scope' => 'page'],
            'DUPLICATE_CONTENT' => ['group' => 'content', 'severity' => 'medium', 'weight' => 0.30, 'scope' => 'page'],
            'NEAR_DUPLICATE_CONTENT' => ['group' => 'content', 'severity' => 'low', 'weight' => 0.15, 'scope' => 'page'],
            'LOW_READABILITY' => ['group' => 'content', 'severity' => 'low', 'weight' => 0.08, 'scope' => 'page'],
        ],
    ],

    // Module 4: the page checklist (PageAnalyzer). A page's SEO score is the weighted share of its applicable checks:
    // pass = full weight, warn = half, fail = none; checks that do not apply to a page (e.g. no target keyword) are left out.
    'onpage' => [
        'check_weights' => [
            'title_length' => 10, 'title_unique' => 8, 'meta_length' => 8, 'meta_unique' => 5, 'h1' => 10, 'heading_outline' => 4,
            'keyword_title' => 6, 'keyword_h1' => 4, 'keyword_intro' => 4, 'keyword_url' => 3, 'content_depth' => 9,
            'duplicate_content' => 8, 'internal_links' => 6, 'external_links' => 2, 'image_alt' => 7, 'schema' => 3,
            'canonical' => 5, 'indexable' => 5, 'viewport' => 5, 'readability' => 3, 'search_intent' => 2,
        ],
        'warn_credit' => 0.5,
        'score_bands' => ['poor' => 50, 'fair' => 80],       // below 50 poor, 50-79 fair, 80 and above good
        'median_word_share' => 0.5,                          // content depth warns below this share of the site's median word count
        // Schema markup is expected on the home page and on pages under these first path segments.
        'schema_paths' => ['blog', 'news', 'article', 'articles', 'product', 'products', 'shop', 'service', 'services', 'faq', 'recipe', 'event', 'events'],
        'max_keywords' => 50,
        'max_page_keywords' => 500,
        'near_duplicate_bucket_cap' => 200,                  // LSH buckets larger than this are boilerplate collisions and skipped
    ],

    // Module 4: rule-based search intent. Whole-word phrases with a weight; the highest total wins, a tie or no match = unclear.
    'intent' => [
        'phrases' => [
            'informational' => [
                'how to' => 3, 'what is' => 3, 'what are' => 3, 'why' => 2, 'guide' => 2, 'tutorial' => 2, 'tips' => 2, 'learn' => 2,
                'meaning' => 2, 'definition' => 2, 'examples' => 1, 'example' => 1, 'ideas' => 1, 'checklist' => 1, 'ways to' => 2,
                'difference between' => 3, 'explained' => 2, 'how' => 1, 'what' => 1, 'when' => 1, 'who' => 1, 'does' => 1,
            ],
            'commercial' => [
                'best' => 2, 'top' => 1, 'review' => 2, 'reviews' => 2, 'vs' => 3, 'versus' => 3, 'compare' => 3, 'comparison' => 3,
                'alternative' => 2, 'alternatives' => 2, 'worth it' => 2, 'pricing' => 2, 'price' => 1, 'cost' => 1, 'recommended' => 1,
            ],
            'transactional' => [
                'buy' => 3, 'order' => 3, 'purchase' => 3, 'coupon' => 3, 'discount' => 3, 'deal' => 2, 'deals' => 2, 'for sale' => 3,
                'free shipping' => 3, 'download' => 2, 'subscribe' => 2, 'sign up' => 2, 'get a quote' => 3, 'quote' => 1, 'book' => 2,
                'hire' => 2, 'cheap' => 2, 'shop' => 1, 'add to cart' => 3,
            ],
            'navigational' => [
                'login' => 3, 'log in' => 3, 'sign in' => 3, 'official site' => 3, 'official website' => 3, 'contact us' => 3,
                'customer service' => 2, 'my account' => 3, 'homepage' => 2, 'careers' => 2, 'about us' => 2,
            ],
            'local' => [
                'near me' => 4, 'nearby' => 3, 'open now' => 3, 'closest' => 3, 'in my area' => 3, 'local' => 1, 'directions to' => 3,
            ],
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
        // Module 6 additions (documented in docs/module-reports/module-06.md)
        'window_days' => 28,                 // the current window; the previous window is the same length directly before it
        'quick_win_target_position' => 3,    // estimated gain assumes the keyword reaches this position
        'low_ctr_max_position' => 10,        // the benchmark CTR curve is only meaningful on the first page
        'trend_min_clicks' => 5,             // a declining keyword needs at least this many clicks in the previous window
        'cannibalization_dominant_share' => 0.7, // one URL with at least this share of the impressions means no cannibalization
        'auto_track_limit' => 500,           // keywords created from Search Console are tracked until this many are tracked
        'max_per_project' => 50000,
        'history_days' => 90,                // ranking history written when a keyword is tracked or first imported
        'snapshot_days' => 10,               // days re-written by each daily refresh (covers the Search Console overlap)
        'import_max_rows' => 1000, 'import_max_kb' => 1024,
        'max_tags' => 10, 'provider_batch' => 100, 'provider_stale_days' => 7, 'provider_max_per_run' => 500,
        'confidence' => ['base' => 0.5, 'crawl_and_search' => 0.2, 'deterministic' => 0.15],
        // Ease per opportunity type (config('seo.opportunity.ease') values: easy 1.0, medium 0.6, hard 0.3).
        'ease' => ['quick_win' => 'medium', 'low_ctr' => 'easy', 'declining' => 'medium', 'rising' => 'medium', 'cannibalization' => 'hard'],
    ],

    // Module 7: competitors and content gaps (documented in docs/module-reports/module-07.md).
    'competitors' => [
        'max_per_project' => 5,                  // used when the plan has no "competitors" limit
        'crawl' => ['max_pages' => 50, 'max_depth' => 2, 'min_delay_ms' => 1000, 'max_body_kb' => 1024, 'max_crawl_delay_ms' => 10000, 'sitemap_seed' => 30],
        'gap_similarity_threshold' => 0.35,      // a topic whose closest page of ours is less similar than this is "not covered"
        'min_page_words' => 60,                  // shorter competitor pages (menus, thank-you pages) are not topics
        'single_competitor_min_pages' => 2,      // one competitor alone counts as meaningful coverage from this many related pages
        'group_similarity' => 0.4,               // competitor pages at least this similar (TF-IDF cosine) are one topic
        'weak_page_ratio' => 0.6,                // our similar page with fewer than this share of the competitors' median words is "weak"
        'keyword_limit' => 500,                  // ranking keywords read from the provider per competitor
        'max_competitor_position' => 30,         // a competitor keyword ranking worse than this is not a gap
        'our_min_position' => 50,                // we have no "meaningful ranking" when worse than this (or no impressions)
        'topics_per_page' => 25, 'topics_per_competitor' => 12, 'headings_per_page' => 40,
        'max_gaps' => 300, 'max_subtopics' => 6, 'suggestions_limit' => 10,
        'refresh_cooldown_minutes' => 10, 'stale_after_minutes' => 90, 'refresh_days' => 7,
    ],

    'ai' => [
        'driver' => env('LLM_DRIVER', 'fake'),
        'model' => env('LLM_MODEL'),
        'base_url' => env('LLM_BASE_URL'),
        'daily_request_limit' => (int) env('LLM_DAILY_REQUEST_LIMIT', 1000),
        'max_retries' => (int) env('LLM_MAX_RETRIES', 2),
        'max_prompt_chars' => 12000,
        'temperature' => 0.2,
        // Secret: .env only, never shown, logged or stored in the database (decision D3).
        'api_key' => env('LLM_API_KEY'),
        'timeout_seconds' => (int) env('LLM_TIMEOUT_SECONDS', 60),
        'max_groups_per_run' => 20,          // recommendation subjects handled by one job run (the rest wait for the next run)
        'fallback_confidence' => ['issue' => 85, 'opportunity' => 70, 'keyword_gap' => 65, 'content_gap' => 60],   // used only for rule-based advice (no model involved)
        'links' => ['max_targets' => 30, 'per_target' => 2, 'max_per_source' => 3, 'min_similarity' => 0.12, 'max_pages' => 400],
        'intent_batch' => 25,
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
        'max_schedule_days' => 90,
        'execution_timeout_minutes' => 15,   // an action stuck in "executing" longer than this is marked failed
        'backoff' => [60, 300, 900],
        'stale_check' => true,
    ],

    'alerts' => [
        'traffic_drop_pct' => 30, 'baseline_weeks' => 4, 'min_clicks_for_alert' => 50,
        'ranking_change_positions' => 5, 'grouping_window_minutes' => 60,
        // Module 11 (thresholds of every rule are listed in docs/ARCHITECTURE.md, "Alert rules")
        'traffic_sigma' => 2,                    // a traffic drop must also exceed this many standard deviations of the normal weekly variation
        'ranking_min_impressions' => 50,         // keywords with fewer impressions in the two compared weeks are noise and ignored
        'opportunity_min_score' => 70,           // new quick wins at or above this score raise an info alert
        'score_drop_points' => 10,               // health score drop between two analysed crawls
        'sync_failing_days' => 2,                // Google sync failing this long raises an integration alert
        'storm_cap_per_hour' => 10,              // new alerts per project and hour; beyond it they are folded into existing alerts
        'retention_days' => 180,                 // resolved alerts older than this are deleted by alerts:prune
    ],

    // Module 11: monitoring and verification of executed changes.
    'monitoring' => [
        'snapshot_recompute_days' => 4,          // Google data arrives late: the daily snapshot re-computes the last days
        'key_pages' => 50,                       // top pages by clicks (28 days) checked daily between crawls, plus the home page
        'key_page_delay_ms' => 1000,             // politeness delay between two key-page requests
        'regression_days' => 30,                 // completed changes are re-checked daily for this many days
    ],
    'verification' => [
        'delay_seconds' => (int) env('SEO_VERIFICATION_DELAY_SECONDS', 5),   // wait after a write before the first live check (0 = none, e.g. tests)
        'recheck_minutes' => [10, 60, 1440],     // re-checks when the first check could not prove the change (cache, site down)
    ],

    'reports' => [
        // Module 12: the report sections in their fixed order (guide M12.4). The previous placeholder list was not read anywhere.
        'sections' => ['executive_summary', 'seo_health', 'technical', 'on_page', 'keywords', 'traffic', 'content', 'opportunities', 'completed_actions', 'recommendations', 'next_steps'],
        'retention_days' => 365,                 // reports:prune deletes reports (and their files) older than this
        'max_in_flight' => 2,                    // reports queued or generating at the same time per project
        'max_days' => 366,                       // longest period of one report
        'max_title' => 120,
        'max_notes' => 1000,
        'top_n' => 20,                           // rows per table in the PDF ("top N"; the CSV exports have everything)
        'share_default_days' => 14,
        'share_max_days' => 90,
        'logo_max_kb' => 2048,
        'job_timeout' => 300,
        // White-label: hiding "Generated by SEO EXPERT" depends on a plan flag from Extension E3, which does not exist yet: always shown.
        'can_hide_credit' => false,
    ],

    // Module 12: dashboard summaries and chart endpoints.
    'dashboard' => [
        'series_days' => 180,                    // daily series kept in the summary: 90 days shown + 90 days for the comparison
        'chart_cache_seconds' => 300,            // chart endpoints are cached this long per project (cleared on refresh)
        'stale_minutes' => 360,                  // a summary older than this is recomputed when the dashboard is opened
    ],

    'sync' => [
        'overlap_days' => 3,
        'backfill_days' => 90,
        'max_backfill_days' => 486,   // 16 months, the Search Console retention
        'chunk_days' => 7,
        'lag_days' => 2,              // Search Console data is final about two days late
        'batch_size' => 1000,         // rows per upsert
        'page_size' => 25000,         // rows per Search Console request
        'manual_cooldown_minutes' => 10,
    ],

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
        // Module A1
        'setup_link_hours' => 24,
        'subscription_period_days' => 30,
        'repeated_error_threshold' => 5,   // same failure this many times within an hour -> one "repeated error" problem
        'alert_storm_cap_per_hour' => 20,  // more new alerts than this in an hour are folded into the latest one
        // Failed jobs an administrator may restart. The execution queue is never listed (decision C8).
        'retryable_queues' => ['crawl', 'sync', 'ai', 'reports', 'default'],
    ],

    /*
     * Module A1 settings registry (FR-48). Only keys listed here can be changed by the Super Admin.
     * Never add: crawler.respect_robots, crawler.allow_private_hosts, SSRF settings, the action risk map,
     * approval flags, audit settings or encryption keys. Secrets (LLM key, SMTP password) stay in .env (decision D3).
     * 'config' = the configuration key the value overrides; the database override beats .env.
     */
    'admin_settings' => [
        'crawler.max_pages' => ['group' => 'Crawler', 'label' => 'Maximum pages per crawl', 'type' => 'int', 'config' => 'seo.crawler.max_pages', 'min' => 10, 'max' => 5000, 'help' => 'Upper limit of pages one crawl may fetch (a plan can lower it further).'],
        'crawler.max_depth' => ['group' => 'Crawler', 'label' => 'Maximum crawl depth', 'type' => 'int', 'config' => 'seo.crawler.max_depth', 'min' => 1, 'max' => 10, 'help' => 'How many link levels from the home page a crawl follows.'],
        'crawler.delay_ms' => ['group' => 'Crawler', 'label' => 'Delay between requests (ms)', 'type' => 'int', 'config' => 'seo.crawler.delay_ms', 'min' => 100, 'max' => 10000, 'help' => 'Pause between two requests to the same website (politeness).'],
        'alerts.email_enabled' => ['group' => 'Alerts and email', 'label' => 'Send alert emails', 'type' => 'bool', 'config' => 'seo.alerts.email_enabled', 'default' => true, 'help' => 'Master switch for alert emails. In-app alerts are always kept.'],
        'alerts.grouping_window_minutes' => ['group' => 'Alerts and email', 'label' => 'Alert grouping window (minutes)', 'type' => 'int', 'config' => 'seo.alerts.grouping_window_minutes', 'min' => 5, 'max' => 1440, 'help' => 'The same alert inside this window is counted once instead of sent again.'],
        'mail.from_name' => ['group' => 'Alerts and email', 'label' => 'Email sender name', 'type' => 'string', 'config' => 'mail.from.name', 'max_length' => 120, 'help' => 'Shown as the sender of platform emails.'],
        'mail.from_address' => ['group' => 'Alerts and email', 'label' => 'Email sender address', 'type' => 'email', 'config' => 'mail.from.address', 'help' => 'Must be a valid email address.'],
        'ai.driver' => ['group' => 'AI provider', 'label' => 'AI driver', 'type' => 'enum', 'config' => 'seo.ai.driver', 'options' => ['fake', 'openai', 'anthropic'], 'help' => 'Which AI adapter is used. The API key stays in .env.'],
        'ai.model' => ['group' => 'AI provider', 'label' => 'AI model', 'type' => 'string', 'config' => 'seo.ai.model', 'max_length' => 120, 'help' => 'Model name sent to the provider.'],
        'ai.base_url' => ['group' => 'AI provider', 'label' => 'AI base URL', 'type' => 'https_url', 'config' => 'seo.ai.base_url', 'help' => 'Must be an https URL. Leave unset for the provider default.'],
        'ai.daily_request_limit' => ['group' => 'AI provider', 'label' => 'AI requests per day', 'type' => 'int', 'config' => 'seo.ai.daily_request_limit', 'min' => 0, 'max' => 100000, 'help' => '0 switches AI requests off.'],
    ],
    // Shown in the settings screen as "managed in .env" (decision D3).
    'admin_secret_keys' => ['ai.api_key' => 'AI API key (LLM_API_KEY)', 'mail.smtp_password' => 'SMTP password (MAIL_PASSWORD)'],

];
