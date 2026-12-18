<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Module 7 (guide §6.9). Competitor page bodies are never stored: only title, headings, a short summary, word count and topic terms.
        Schema::create('competitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 255);
            $table->string('base_url', 255);
            $table->string('name', 120);
            $table->string('source', 10)->default('manual');            // manual | suggested
            $table->string('status', 10)->default('active');            // active | disabled
            $table->string('crawl_status', 10)->default('never');       // never | queued | running | completed | blocked | failed
            $table->timestamp('last_crawled_at')->nullable();
            $table->unsignedSmallInteger('pages_found')->default(0);
            // null = no keyword-data provider has been asked (nothing is estimated).
            $table->unsignedInteger('keywords_found')->nullable();
            $table->unsignedInteger('shared_keywords')->nullable();
            $table->double('avg_position')->nullable();
            $table->timestamp('keywords_fetched_at')->nullable();
            $table->text('note')->nullable();
            $table->json('topics')->nullable();                          // top topic phrases of the crawled pages
            $table->timestamps();

            $table->unique(['project_id', 'domain']);
        });

        Schema::create('competitor_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competitor_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->char('url_hash', 40);
            $table->string('title', 500)->nullable();
            $table->json('headings')->nullable();                        // [{level, text}], capped
            $table->string('summary', 500)->nullable();                  // the first 500 characters of visible text, never the whole page
            $table->unsignedInteger('word_count')->default(0);
            $table->json('topics')->nullable();                          // term => weight
            $table->json('schema_types')->nullable();
            $table->unsignedInteger('internal_links')->default(0);
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['competitor_id', 'url_hash']);
        });

        Schema::create('competitor_keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competitor_id')->constrained()->cascadeOnDelete();
            $table->string('keyword', 255);
            $table->string('normalized', 255)->collation('utf8mb4_bin');
            $table->double('position')->nullable();
            $table->unsignedBigInteger('volume')->nullable();
            $table->text('url')->nullable();
            $table->timestamp('fetched_at')->nullable();
            $table->timestamps();

            $table->unique(['competitor_id', 'normalized']);
        });

        Schema::create('competitor_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('domain', 255);
            $table->string('name', 120);
            $table->unsignedInteger('shared_keywords')->nullable();
            $table->unsignedTinyInteger('overlap')->nullable();         // percent
            $table->string('status', 10)->default('pending');           // pending | dismissed | accepted
            $table->timestamps();

            $table->unique(['project_id', 'domain']);
        });

        Schema::create('gap_clusters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('key', 60);
            $table->string('name', 120);
            $table->string('pillar', 255);
            $table->json('terms')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'key']);
        });

        Schema::create('keyword_gaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('keyword', 255);
            $table->string('normalized', 255)->collation('utf8mb4_bin');
            $table->string('intent', 16)->nullable();
            $table->unsignedBigInteger('volume')->nullable();
            $table->unsignedTinyInteger('difficulty')->nullable();
            $table->string('cluster', 60)->nullable();
            $table->double('our_position')->nullable();
            $table->json('competitors');                                 // [{id, position}]
            $table->unsignedTinyInteger('score')->default(0);
            $table->string('status', 10)->default('open');              // open | planned | dismissed
            $table->timestamp('detected_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'normalized']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('content_gaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('topic', 255);
            $table->char('topic_hash', 40);
            $table->string('intent', 16)->nullable();
            $table->string('cluster', 60)->nullable();
            $table->json('competitor_ids');
            $table->unsignedSmallInteger('related_pages')->default(0);
            $table->string('content_type', 20);
            $table->string('action', 20);                                // create_new | improve_existing | expand_subtopics | refresh | supporting
            $table->double('similarity')->default(0);
            $table->text('our_page')->nullable();
            $table->string('title', 255);
            $table->string('slug', 255);
            $table->json('missing')->nullable();
            $table->unsignedTinyInteger('score')->default(0);
            $table->string('status', 10)->default('open');              // open | planned | dismissed
            $table->timestamp('detected_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'topic_hash']);
            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['content_gaps', 'keyword_gaps', 'gap_clusters', 'competitor_suggestions', 'competitor_keywords', 'competitor_pages', 'competitors'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
