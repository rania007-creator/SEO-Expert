<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 11 — Verification, Monitoring and Alerts (guide §6.9). New tables only; nothing existing is changed.
 * `key_page_checks` is an addition to the guide: it remembers the last state of each key page so a page that newly turns 404/5xx/noindex
 * between two crawls can be told apart from one that was already broken.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('metric_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            // Search Console (null = no data for that day, not zero)
            $table->unsignedInteger('clicks')->nullable();
            $table->unsignedInteger('impressions')->nullable();
            $table->double('ctr')->nullable();
            $table->double('avg_position')->nullable();
            // Google Analytics (organic channel)
            $table->unsignedInteger('organic_users')->nullable();
            $table->unsignedInteger('sessions')->nullable();
            // Latest crawl as of that day
            $table->unsignedTinyInteger('health_score')->nullable();
            $table->unsignedInteger('errors_404')->nullable();
            $table->unsignedInteger('errors_5xx')->nullable();
            $table->unsignedInteger('issues_open')->nullable();
            $table->unsignedInteger('actions_completed')->default(0);
            $table->foreignId('crawl_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'date']);
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('severity', 12)->default('warning');
            $table->string('title');
            $table->string('message', 1000);
            $table->json('data')->nullable();
            $table->char('fingerprint', 40);
            $table->string('status', 16)->default('open');   // open | acknowledged | resolved
            $table->timestamp('first_triggered_at');
            $table->timestamp('last_triggered_at');
            $table->unsignedInteger('occurrences')->default(1);
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->boolean('auto_resolved')->default(false);
            $table->timestamps();

            $table->index(['project_id', 'status', 'last_triggered_at']);
            $table->index(['project_id', 'fingerprint']);
            $table->index(['project_id', 'type']);
        });

        Schema::create('alert_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);                       // an alert type, or '*' for the project-wide default and the digest choice
            $table->boolean('email_enabled')->default(false);
            $table->boolean('in_app_enabled')->default(true);
            $table->boolean('digest')->default(false);        // only on the '*' row: one daily e-mail summary instead of single e-mails
            $table->timestamps();

            $table->unique(['user_id', 'project_id', 'type']);
        });

        Schema::create('verification_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('action_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 16)->default('recheck');   // recheck (after a write) | regression (daily guard) | manual
            $table->timestamp('scheduled_for');
            $table->string('status', 16)->default('pending'); // pending | verified | mismatch | unreachable | cancelled
            $table->json('result')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'scheduled_for']);
            $table->index('action_id');
        });

        Schema::create('key_page_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->text('url');
            $table->char('url_hash', 40);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->string('problem', 24)->nullable();        // null = fine; not_found | server_error | noindex | redirect | robots | unreachable
            $table->string('previous_problem', 24)->nullable();
            $table->unsignedInteger('clicks_28d')->default(0);
            $table->timestamp('problem_since')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'url_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('key_page_checks');
        Schema::dropIfExists('verification_checks');
        Schema::dropIfExists('alert_preferences');
        Schema::dropIfExists('alerts');
        Schema::dropIfExists('metric_snapshots');
    }
};
