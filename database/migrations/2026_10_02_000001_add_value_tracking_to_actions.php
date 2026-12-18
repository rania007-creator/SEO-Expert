<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('actions', function (Blueprint $table) {
            // false = the original value is UNKNOWN (no crawl data); true = `current_value` is what the page really had (an empty string is then a real empty value).
            $table->boolean('current_known')->default(false)->after('current_value');
            // Where the proposed value came from: ai | rule (generated from the page's own content) | person (edited by a member). Null: none yet.
            $table->string('value_source', 8)->nullable()->after('proposed_value');
            $table->text('value_note')->nullable()->after('value_source');   // why a value was generated, or why none could be
        });
    }

    public function down(): void
    {
        Schema::table('actions', function (Blueprint $table) {
            $table->dropColumn(['current_known', 'value_source', 'value_note']);
        });
    }
};
