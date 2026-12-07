<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Facts about the whole site that the audit needs but a page row cannot hold (robots.txt, sitemap) and
        // the state of the analysis that runs after the crawl.
        Schema::table('crawls', function (Blueprint $table) {
            $table->json('site_facts')->nullable()->after('warnings');
            $table->string('analysis_status', 16)->nullable()->after('site_facts');
            $table->text('analysis_error')->nullable()->after('analysis_status');
            $table->timestamp('analyzed_at')->nullable()->after('analysis_error');
            $table->json('rule_errors')->nullable()->after('analyzed_at');
        });

        // The link target exactly as written on the page may have carried tracking parameters (utm_*, gclid...):
        // the stored URL is normalized, so the fact is kept here for DUPLICATE_URL_PARAMS.
        Schema::table('page_links', function (Blueprint $table) {
            $table->boolean('had_tracking_params')->default(false)->after('is_nofollow');
        });

        // Core Web Vitals signals from PageSpeed Insights (only when a key is configured).
        Schema::table('pages', function (Blueprint $table) {
            $table->json('page_metrics')->nullable()->after('meta_refresh_url');
        });

        Schema::create('issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            // crawl:prune deletes the page rows of old crawls but keeps the issue summaries.
            $table->foreignId('page_id')->nullable()->constrained('pages')->nullOnDelete();
            $table->string('rule_code', 64);
            $table->string('group', 16);
            $table->string('severity', 12);
            $table->json('evidence')->nullable();
            $table->string('status', 12)->default('open');
            $table->boolean('is_regression')->default(false);
            $table->text('ignore_reason')->nullable();
            $table->foreignId('ignored_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ignored_at')->nullable();
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('fixed_at')->nullable();
            $table->char('fingerprint', 40);
            $table->timestamps();

            $table->unique(['crawl_id', 'fingerprint']);
            $table->index(['project_id', 'status']);
            $table->index(['crawl_id', 'rule_code']);
            $table->index(['crawl_id', 'severity']);
            $table->index(['crawl_id', 'group']);
            $table->index(['project_id', 'fingerprint']);
            $table->index('page_id');
        });

        Schema::create('crawl_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('overall')->nullable();
            $table->unsignedTinyInteger('technical')->nullable();
            $table->unsignedTinyInteger('on_page')->nullable();
            $table->unsignedTinyInteger('content')->nullable();
            $table->unsignedTinyInteger('performance')->nullable();
            $table->unsignedTinyInteger('authority')->nullable();
            $table->json('counts')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
        });

        // In-app notifications (Laravel database channel).
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('crawl_scores');
        Schema::dropIfExists('issues');
        Schema::table('pages', fn (Blueprint $t) => $t->dropColumn('page_metrics'));
        Schema::table('page_links', fn (Blueprint $t) => $t->dropColumn('had_tracking_params'));
        Schema::table('crawls', fn (Blueprint $t) => $t->dropColumn(['site_facts', 'analysis_status', 'analysis_error', 'analyzed_at', 'rule_errors']));
    }
};
