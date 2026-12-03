<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A domain can be verified by only one project at a time: enforced by a unique index on a column that
        // is the domain while the project is verified and NULL otherwise (MySQL allows many NULLs).
        Schema::table('projects', function (Blueprint $table) {
            $table->string('verified_domain')->nullable()->unique()->after('verified_at');
            $table->timestamp('verification_checked_at')->nullable()->after('verified_domain');
        });

        Schema::create('crawls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16)->default('queued');
            $table->string('trigger', 16)->default('manual');
            // Equals project_id while the crawl is queued/running and NULL afterwards: the unique index is the
            // "one running crawl per project" lock.
            $table->unsignedBigInteger('active_project_id')->nullable()->unique();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unsignedInteger('pages_found')->default(0);
            $table->unsignedInteger('pages_crawled')->default(0);
            $table->unsignedInteger('queue_size')->default(0);
            $table->unsignedInteger('errors_count')->default(0);
            $table->unsignedTinyInteger('progress_pct')->default(0);
            $table->json('config_snapshot')->nullable();
            $table->json('warnings')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['project_id', 'created_at']);
        });

        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->char('url_hash', 40);
            $table->text('normalized_url');
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('fetch_error', 40)->nullable();
            $table->boolean('blocked_by_robots')->default(false);
            $table->string('content_type', 191)->nullable();
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedSmallInteger('depth')->default(0);
            $table->json('redirect_path')->nullable();
            $table->text('final_url')->nullable();
            $table->text('title')->nullable();
            $table->text('meta_description')->nullable();
            $table->unsignedSmallInteger('h1_count')->default(0);
            $table->json('h1')->nullable();
            $table->json('headings')->nullable();
            $table->text('canonical_url')->nullable();
            $table->string('robots_meta', 191)->nullable();
            $table->string('x_robots_tag', 191)->nullable();
            $table->boolean('is_indexable')->default(false);
            $table->unsignedInteger('word_count')->default(0);
            $table->char('content_hash', 40)->nullable();
            $table->string('text_excerpt', 500)->nullable();
            $table->json('schema_types')->nullable();
            $table->boolean('has_viewport')->default(false);
            $table->string('lang', 32)->nullable();
            $table->boolean('has_open_graph')->default(false);
            $table->unsignedInteger('scripts_count')->default(0);
            $table->unsignedInteger('stylesheets_count')->default(0);
            $table->unsignedInteger('images_count')->default(0);
            $table->unsignedInteger('mixed_content_count')->default(0);
            $table->text('meta_refresh_url')->nullable();
            $table->boolean('in_sitemap')->default(false);
            $table->unsignedInteger('inbound_links')->default(0);
            $table->unsignedInteger('outbound_internal')->default(0);
            $table->unsignedInteger('outbound_external')->default(0);
            $table->boolean('is_orphan')->default(false);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['crawl_id', 'url_hash']);
            $table->index(['project_id', 'crawl_id']);
            $table->index(['crawl_id', 'status_code']);
            $table->index(['crawl_id', 'depth']);
            $table->index(['crawl_id', 'content_hash']);
        });

        Schema::create('page_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_page_id')->constrained('pages')->cascadeOnDelete();
            $table->text('to_url');
            $table->char('to_url_hash', 40);
            $table->foreignId('to_page_id')->nullable()->constrained('pages')->nullOnDelete();
            $table->boolean('is_internal')->default(true);
            $table->string('anchor_text', 500)->nullable();
            $table->string('rel', 191)->nullable();
            $table->boolean('is_nofollow')->default(false);

            $table->index(['crawl_id', 'to_url_hash']);
            $table->index(['crawl_id', 'to_page_id']);
            $table->index('from_page_id');
        });

        Schema::create('page_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->cascadeOnDelete();
            $table->text('src');
            $table->text('alt')->nullable();
            $table->boolean('has_alt')->default(false);
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();

            $table->index('page_id');
        });

        Schema::create('sitemap_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('crawl_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->char('url_hash', 40);
            $table->string('lastmod', 40)->nullable();
            // Filled by LinkGraph: the crawled page for this URL and whether it errored / was never crawled.
            $table->foreignId('page_id')->nullable()->constrained('pages')->nullOnDelete();
            $table->boolean('crawled')->default(false);
            $table->boolean('has_error')->default(false);

            $table->unique(['crawl_id', 'url_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sitemap_entries');
        Schema::dropIfExists('page_images');
        Schema::dropIfExists('page_links');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('crawls');
        Schema::table('projects', function (Blueprint $table) {
            $table->dropUnique(['verified_domain']);
            $table->dropColumn(['verified_domain', 'verification_checked_at']);
        });
    }
};
