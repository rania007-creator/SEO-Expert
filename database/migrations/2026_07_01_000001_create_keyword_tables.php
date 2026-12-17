<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Module 6 (guide §6.9): one row per keyword of a project. Figures (28-day window and the 28 days before) are derived from
        // search_metrics and refreshed by KeywordSyncService; volume and difficulty are only ever filled by a keyword-data provider.
        Schema::create('keywords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('keyword', 255);
            // Lower-cased, whitespace-collapsed; binary collation so "ö" and "o" stay different keywords.
            $table->string('normalized', 255)->collation('utf8mb4_bin');
            $table->string('intent', 16)->nullable();
            $table->boolean('intent_manual')->default(false);
            $table->unsignedBigInteger('volume')->nullable();
            $table->unsignedTinyInteger('difficulty')->nullable();
            $table->timestamp('provider_checked_at')->nullable();
            $table->string('source', 8)->default('manual');            // gsc | manual | import
            $table->text('target_url')->nullable();
            $table->boolean('is_tracked')->default(true);
            $table->json('tags')->nullable();
            // Current window (last 28 days) and previous window; null position = no impressions in that window.
            $table->double('current_position')->nullable();
            $table->double('previous_position')->nullable();
            $table->unsignedInteger('current_clicks')->default(0);
            $table->unsignedInteger('current_impressions')->default(0);
            $table->unsignedInteger('previous_clicks')->default(0);
            $table->unsignedInteger('previous_impressions')->default(0);
            $table->text('best_url')->nullable();
            $table->date('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'normalized']);
            $table->index(['project_id', 'current_clicks']);
            $table->index(['project_id', 'is_tracked']);
            $table->index(['project_id', 'intent']);
        });

        Schema::create('keyword_rankings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('keyword_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->double('position');
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->double('ctr')->default(0);
            $table->text('url')->nullable();
            $table->timestamps();

            $table->unique(['keyword_id', 'date']);
            $table->index(['project_id', 'date']);
        });

        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('keyword_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 20);     // quick_win | low_ctr | declining | rising | cannibalization | content_gap
            // sha1 of the subject (query, or query + page): detection refreshes the same row instead of adding a duplicate.
            $table->char('subject_hash', 40);
            $table->string('query', 255);
            $table->text('url')->nullable();
            $table->json('metrics')->nullable();
            $table->text('evidence');
            $table->text('action')->nullable();
            $table->unsignedInteger('gain')->default(0);     // estimated extra clicks per 28 days
            $table->unsignedTinyInteger('score')->default(0);
            $table->string('priority', 8)->default('low');
            $table->string('status', 10)->default('open');   // open | dismissed
            $table->timestamp('detected_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'type', 'subject_hash']);
            $table->index(['project_id', 'status', 'score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunities');
        Schema::dropIfExists('keyword_rankings');
        Schema::dropIfExists('keywords');
    }
};
