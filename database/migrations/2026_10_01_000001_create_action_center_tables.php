<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Module 9 (guide §6.9). `status` is written only by App\Services\Actions\ActionWorkflow.
        Schema::create('actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('recommendation_id')->nullable();   // plain id: a regenerated recommendation keeps its action
            $table->unsignedBigInteger('page_id')->nullable();
            $table->string('type', 32);                                    // ActionType
            $table->string('risk_level', 8);                               // from config('seo.actions.risk'), never from the AI
            $table->string('status', 20);                                  // ActionStatus
            $table->string('priority', 8)->default('medium');
            $table->string('title', 255);
            $table->text('target_ref')->nullable();                        // the page url the change applies to
            $table->string('element', 80)->nullable();
            $table->text('current_value')->nullable();                     // read from crawl data when the action was created
            $table->text('proposed_value')->nullable();
            $table->text('edited_value')->nullable();                      // set when a person changed the proposal
            $table->boolean('is_ai')->default(false);
            $table->text('reason')->nullable();
            $table->json('evidence')->nullable();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->char('approved_value_hash', 40)->nullable();
            $table->timestamp('scheduled_for')->nullable();
            $table->timestamp('confirmed_high_risk_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->char('confirmation_hash', 64)->nullable();             // one-time high-risk token (hashed), bound to confirmation_user_id
            $table->unsignedBigInteger('confirmation_user_id')->nullable();
            $table->timestamp('confirmation_expires_at')->nullable();
            $table->text('rejected_reason')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('lock_token', 40)->nullable();                  // set while an execution owns the action
            $table->text('execution_message')->nullable();                 // last visible message, e.g. "Connect a website integration"
            $table->text('last_error')->nullable();
            $table->string('verification_status', 12)->nullable();         // verified | failed | inconclusive
            $table->text('verification_note')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('detected_at')->nullable();
            $table->timestamp('recommended_at')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('rolled_back_at')->nullable();
            $table->string('idempotency_key', 40)->unique();
            $table->timestamps();

            $table->index(['project_id', 'status']);
            $table->index(['status', 'scheduled_for']);
        });

        Schema::create('action_status_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_id')->constrained()->cascadeOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->unsignedBigInteger('user_id')->nullable();             // null: the system
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['action_id', 'id']);
        });

        Schema::create('action_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->text('body');
            $table->timestamps();
        });

        // One row per execution or rollback attempt: the execution log (message, error, timestamps).
        Schema::create('action_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('action_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->default('execute');                // execute | rollback
            $table->string('status', 10);                                  // running | success | failed | blocked
            $table->text('message')->nullable();
            $table->text('error')->nullable();
            $table->string('verification', 12)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['action_id', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['action_runs', 'action_comments', 'action_status_history', 'actions'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
