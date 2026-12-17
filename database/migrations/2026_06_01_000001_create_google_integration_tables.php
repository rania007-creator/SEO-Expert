<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Module 5: one row per project and provider. For Google, the Search Console row is the connection (it owns the
        // encrypted tokens); the chosen Analytics property is kept in meta.ga_property.
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider', 32);
            $table->string('status', 16)->default('connected');
            $table->string('external_account')->nullable();
            $table->string('property_identifier', 500)->nullable();
            // Laravel "encrypted:array" cast: the column only ever holds ciphertext.
            $table->text('credentials')->nullable();
            $table->json('scopes')->nullable();
            $table->timestamp('token_expires_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            // Newest day already imported per source (GSC dates are Pacific Time); the next sync resumes from here.
            $table->date('search_synced_through')->nullable();
            $table->date('analytics_synced_through')->nullable();
            $table->text('last_error')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'provider']);
            $table->index(['provider', 'status']);
        });

        Schema::create('search_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->text('query');
            $table->char('query_hash', 40);
            $table->text('page_url');
            $table->char('page_hash', 40);
            $table->char('country', 3)->default('ZZZ');
            $table->string('device', 10)->default('other');
            // '' for the main report; the appearance type (rows of the separate searchAppearance run, which have no query/page).
            $table->string('search_appearance', 64)->default('');
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->double('ctr')->default(0);
            $table->double('position')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'date', 'query_hash', 'page_hash', 'country', 'device', 'search_appearance'], 'search_metrics_unique');
            $table->index(['project_id', 'date']);
            $table->index(['project_id', 'page_hash']);
            $table->index(['project_id', 'query_hash']);
        });

        // kind: total (organic, one row per day) | landing | source (organic) | channel (all channels, for context).
        Schema::create('analytics_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('kind', 12);
            $table->text('dimension');
            $table->char('dimension_hash', 40);
            $table->unsignedInteger('sessions')->default(0);
            $table->unsignedInteger('users')->default(0);
            $table->unsignedInteger('engaged_sessions')->default(0);
            $table->double('engagement_rate')->default(0);
            $table->unsignedInteger('conversions')->default(0);
            $table->timestamps();

            $table->unique(['project_id', 'date', 'kind', 'dimension_hash'], 'analytics_metrics_unique');
            $table->index(['project_id', 'kind', 'date']);
        });

        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 16);          // backfill | incremental | manual
            $table->string('status', 16)->default('queued');   // queued | running | success | partial | failed
            $table->date('from_date')->nullable();
            $table->date('to_date')->nullable();
            $table->unsignedInteger('chunks_total')->default(0);
            $table->unsignedInteger('chunks_done')->default(0);
            $table->unsignedInteger('rows_search')->default(0);
            $table->unsignedInteger('rows_analytics')->default(0);
            $table->unsignedInteger('rows_imported')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['integration_id', 'created_at']);
            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_runs');
        Schema::dropIfExists('analytics_metrics');
        Schema::dropIfExists('search_metrics');
        Schema::dropIfExists('integrations');
    }
};
