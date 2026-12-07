<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            // Module 4: page score, near-duplicate fingerprint, readability, the page's main keyword and the opening text.
            $table->unsignedTinyInteger('seo_score')->nullable()->after('is_orphan');
            $table->json('shingle_signature')->nullable()->after('seo_score');
            $table->smallInteger('readability')->nullable()->after('shingle_signature');
            $table->string('target_keyword', 120)->nullable()->after('readability');
            $table->string('intro_text', 1000)->nullable()->after('target_keyword');

            $table->index(['crawl_id', 'seo_score']);
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $table->dropIndex(['crawl_id', 'seo_score']);
            $table->dropColumn(['seo_score', 'shingle_signature', 'readability', 'target_keyword', 'intro_text']);
        });
    }
};
