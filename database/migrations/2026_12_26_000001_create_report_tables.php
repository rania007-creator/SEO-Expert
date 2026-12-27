<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 12 — Dashboard and Report Generation (guide §6.9, M12.1, M12.6). New tables only: no existing table is changed.
 *  - dashboard_summaries: precomputed dashboard numbers per project (one row per key), refreshed by RefreshDashboardSummaryJob.
 *  - report_schedules: weekly or monthly reports configured per project (M12.6).
 *  - reports: generated PDF reports; the file lives on the private disk, the share token is stored only as a SHA-256 hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_summaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->string('key', 40);
            $table->json('value');
            $table->timestamp('computed_at');
            $table->timestamps();

            $table->unique(['project_id', 'key']);
        });

        Schema::create('report_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // who created it
            $table->string('title', 120);
            $table->string('frequency', 10);                 // weekly | monthly
            $table->string('day', 10);                       // monday..sunday (weekly) or 1..28 (monthly)
            $table->char('time', 5);                         // HH:MM, UTC
            $table->json('sections');
            $table->json('recipients');                      // user ids chosen when the schedule was saved; only members who opted in receive the link
            $table->boolean('active')->default(true);
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();

            $table->index(['active', 'next_run_at']);
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();   // null for a scheduled report
            $table->string('title', 120);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 12)->default('queued');   // queued | generating | ready | failed
            $table->json('sections');
            $table->text('notes')->nullable();
            $table->string('file_path')->nullable();           // private disk, never a public URL
            $table->unsignedInteger('file_size')->nullable();
            $table->unsignedSmallInteger('pages')->nullable();
            $table->char('share_token_hash', 64)->nullable()->unique();
            $table->timestamp('share_expires_at')->nullable();
            $table->unsignedInteger('share_views')->default(0);
            $table->json('branding')->nullable();              // the branding used for this report (a copy, so later changes do not alter it)
            $table->json('schedule')->nullable();              // the schedule that created it: id, title, frequency
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['project_id', 'id']);
            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
        Schema::dropIfExists('report_schedules');
        Schema::dropIfExists('dashboard_summaries');
    }
};
