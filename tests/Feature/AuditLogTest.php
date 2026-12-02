<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_logger_records_event_with_old_and_new_values(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $row = app(AuditLogger::class)->log('role.changed', null, ['role' => 'viewer'], ['role' => 'editor']);

        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertSame('role.changed', $row->event);
        $this->assertSame($user->id, $row->user_id);
        $this->assertSame(['role' => 'viewer'], $row->old_values);
        $this->assertSame(['role' => 'editor'], $row->new_values);
        $this->assertSame($user->name, $row->meta['user_name']);
    }

    public function test_rows_cannot_be_updated(): void
    {
        $row = AuditLog::create(['event' => 'x']);
        $row->event = 'y';

        $this->expectException(LogicException::class);
        $row->save();
    }

    public function test_rows_cannot_be_deleted(): void
    {
        $row = AuditLog::create(['event' => 'x']);

        $this->expectException(LogicException::class);
        $row->delete();
    }

    public function test_rows_survive_user_deletion(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        app(AuditLogger::class)->log('user.login');
        $user->delete();

        $this->assertDatabaseCount('audit_logs', 1);
    }
}
