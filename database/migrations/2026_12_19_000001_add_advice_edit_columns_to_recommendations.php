<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Module 8 (M8.10): an editor may rewrite the advice text. The text the system wrote is kept in `advice_original` the first time it is
 * edited (so it can be restored and compared); who edited and when is stored next to it. Additive only: existing rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recommendations', function (Blueprint $table) {
            $table->json('advice_original')->nullable()->after('steps');
            $table->unsignedBigInteger('edited_by')->nullable()->after('advice_original');
            $table->timestamp('edited_at')->nullable()->after('edited_by');
        });
    }

    public function down(): void
    {
        Schema::table('recommendations', function (Blueprint $table) {
            $table->dropColumn(['advice_original', 'edited_by', 'edited_at']);
        });
    }
};
