<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Module 8 (guide §6.9). The AI only suggests: nothing here executes a change on a website.
        Schema::create('recommendations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('issue_id')->nullable();          // plain ids: the subject may be replaced by a later crawl or detection run
            $table->unsignedBigInteger('opportunity_id')->nullable();
            $table->unsignedBigInteger('keyword_gap_id')->nullable();
            $table->unsignedBigInteger('content_gap_id')->nullable();
            $table->unsignedBigInteger('page_id')->nullable();
            $table->char('subject_hash', 40);                              // sha1(kind|reference): one open recommendation per subject
            $table->string('category', 12);                                // technical | onpage | content | links | keywords
            $table->string('source', 16);                                  // audit | onpage | keyword_gap | content_gap | search_console
            $table->string('origin', 14)->default('rule_fallback');        // ai | rule_fallback
            $table->string('title', 255);
            $table->text('url')->nullable();
            $table->text('problem');
            $table->text('why');                                           // expected benefit / why it matters
            $table->text('recommendation')->nullable();
            $table->json('steps');
            $table->json('evidence');                                      // list of strings shown to the user
            $table->string('priority', 8);                                 // high | medium | low (set from the data, never by the model)
            $table->string('impact', 8);
            $table->string('effort', 8);
            $table->unsignedTinyInteger('confidence')->default(0);        // 0-100
            $table->unsignedTinyInteger('score')->default(0);
            $table->string('action_type', 32)->nullable();
            $table->text('suggested_value')->nullable();
            $table->string('risk', 8)->default('low');
            $table->string('automation_level', 16)->default('manual');
            $table->string('status', 10)->default('new');                 // new | accepted | done | dismissed
            $table->json('validation_errors')->nullable();
            $table->char('prompt_hash', 40)->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'subject_hash']);
            $table->index(['project_id', 'status']);
        });

        Schema::create('ai_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('purpose', 32);
            $table->string('provider', 20);
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->string('status', 14);                                  // ok | invalid | failed | rate_limited | timeout
            $table->unsignedInteger('duration_ms')->default(0);
            $table->string('error', 255)->nullable();
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
        });

        Schema::create('content_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type', 16);                                    // blog_post | guide | landing_page | comparison | faq
            $table->string('keyword', 120);
            $table->text('page_url')->nullable();
            $table->string('tone', 12);
            $table->string('length', 8);
            $table->string('source', 10);                                  // ai | template
            $table->json('body');
            $table->string('status', 10)->default('draft');               // draft | accepted | discarded
            $table->timestamps();

            $table->index(['project_id', 'created_at']);
        });

        Schema::create('internal_link_suggestions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->text('source_url');
            $table->char('source_hash', 40);
            $table->string('source_title', 255)->nullable();
            $table->text('target_url');
            $table->char('target_hash', 40);
            $table->string('target_title', 255)->nullable();
            $table->string('anchor', 120);
            $table->boolean('needs_insertion')->default(false);          // the anchor phrase is not yet in the source text
            $table->text('reason');
            $table->unsignedTinyInteger('relevance')->default(0);
            $table->string('status', 10)->default('suggested');           // suggested | accepted | dismissed
            $table->timestamps();

            $table->unique(['project_id', 'source_hash', 'target_hash'], 'ils_project_source_target_unique');
            $table->index(['project_id', 'status']);
        });

        Schema::create('keyword_intent_labels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->foreignId('keyword_id')->constrained()->cascadeOnDelete();
            $table->string('rule_intent', 16)->nullable();
            $table->string('ai_intent', 16)->nullable();
            $table->unsignedTinyInteger('confidence')->default(0);
            $table->string('reason', 255)->nullable();
            $table->string('final_intent', 16)->nullable();
            $table->string('status', 10)->default('pending');             // pending | confirmed | overridden
            $table->timestamps();

            $table->unique('keyword_id');
            $table->index(['project_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['keyword_intent_labels', 'internal_link_suggestions', 'content_suggestions', 'ai_requests', 'recommendations'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
