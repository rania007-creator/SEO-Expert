<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Module A1 (Platform Administration). The only change to an existing table is users.suspended_at. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('suspended_at')->nullable()->after('last_login_at');
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->boolean('is_secret')->default(false);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->string('description', 500)->nullable();
            $table->json('limits'); // {projects, pages_per_crawl, team_members}; null value = unlimited
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete(); // the Account Owner
            $table->foreignId('plan_id')->constrained('subscription_plans');
            $table->timestamp('current_period_end')->nullable();
            $table->foreignId('pending_plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->timestamp('pending_effective_at')->nullable();
            $table->unsignedBigInteger('assigned_by')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_problems', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40)->index();
            $table->string('severity', 20)->default('warning');
            $table->string('status', 20)->default('open')->index();
            $table->unsignedBigInteger('project_id')->nullable()->index(); // plain column: survives project deletion
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('source_ref')->nullable();
            $table->string('title');
            $table->json('details')->nullable(); // redacted
            $table->string('fingerprint', 64)->index();
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('first_detected_at');
            $table->timestamp('last_detected_at');
            $table->text('last_action_error')->nullable();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_note')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40)->index();
            $table->string('severity', 20)->default('warning');
            $table->string('title');
            $table->string('message', 500);
            $table->json('data')->nullable();
            $table->string('fingerprint', 64)->index();
            $table->string('status', 20)->default('open')->index();
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('first_triggered_at');
            $table->timestamp('last_triggered_at');
            $table->unsignedBigInteger('acknowledged_by')->nullable();
            $table->timestamps();
        });

        Schema::create('platform_alert_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->boolean('email_enabled')->default(true);
            $table->boolean('in_app_enabled')->default(true);
            $table->timestamps();
            $table->unique(['user_id', 'type']);
        });

        // One-time first-start setup links for a Super Admin created without a password (token stored hashed).
        Schema::create('admin_setup_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['admin_setup_tokens', 'platform_alert_preferences', 'platform_alerts', 'platform_problems', 'subscriptions', 'subscription_plans', 'system_settings'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('suspended_at'));
    }
};
