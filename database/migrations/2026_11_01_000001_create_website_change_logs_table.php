<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 10: one row per change sent to (or refused by) a connected website. The previous value is stored here BEFORE the write, so every
 * applied change can be rolled back. New table only: no Module 1–9 table is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('website_change_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('action_id')->constrained()->cascadeOnDelete();
            $table->foreignId('action_run_id')->nullable()->constrained('action_runs')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();     // who started a rollback (executions run as the system)
            $table->string('kind', 10);                  // execute | rollback
            $table->string('provider', 20);              // wordpress | custom_api
            $table->string('status', 10);                // pending | written | already | refused | failed | unknown | ignored
            $table->json('resource')->nullable();         // what was changed on the website: type, id, url
            $table->string('field', 40)->nullable();      // title, seo.title, content, slug, status, redirect, ...
            $table->longText('previous_value')->nullable();
            $table->longText('applied_value')->nullable();
            $table->text('display_before')->nullable();   // short, readable excerpt for the log (the full values can be large page bodies)
            $table->text('display_after')->nullable();
            $table->text('error')->nullable();
            $table->text('request_summary')->nullable();  // methods, paths and status codes only: never credentials or bodies
            $table->string('idempotency_key', 64)->unique();
            $table->timestamps();

            $table->index(['action_id', 'id']);
            $table->index(['project_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_change_logs');
    }
};
