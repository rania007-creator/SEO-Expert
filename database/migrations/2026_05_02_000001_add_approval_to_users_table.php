<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Module A1 (registration approval). Existing accounts default to "approved", so nobody is locked out. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('approved')->after('suspended_at')->index();
            $table->timestamp('approval_decided_at')->nullable()->after('approval_status');
            $table->unsignedBigInteger('approval_decided_by')->nullable()->after('approval_decided_at');
        });

        // Platform-level project switch (Super Admin). Null = active.
        Schema::table('projects', fn (Blueprint $table) => $table->timestamp('deactivated_at')->nullable()->after('verified_at'));

        // Laravel's standard database-notifications table (in-app notifications of the Super Admin).
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::table('projects', fn (Blueprint $table) => $table->dropColumn('deactivated_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['approval_status', 'approval_decided_at', 'approval_decided_by']));
    }
};
