<?php

namespace Tests\Unit;

use App\Enums\Role;
use App\Models\ProjectInvitation;
use App\Services\Access\ProjectAccess;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class RoleTest extends TestCase
{
    public function test_hierarchy_levels_are_ordered(): void
    {
        $this->assertTrue(Role::Owner->atLeast(Role::SeoManager));
        $this->assertTrue(Role::SeoManager->atLeast(Role::Editor));
        $this->assertTrue(Role::Editor->atLeast(Role::Viewer));
        $this->assertFalse(Role::Viewer->atLeast(Role::Editor));
        $this->assertFalse(Role::Editor->atLeast(Role::SeoManager));
        $this->assertTrue(Role::Viewer->atLeast(Role::Viewer));
    }

    public function test_every_role_pair_follows_levels(): void
    {
        foreach (Role::cases() as $a) {
            foreach (Role::cases() as $b) {
                $this->assertSame($a->level() >= $b->level(), $a->atLeast($b));
            }
        }
    }

    public function test_values_match_database_strings(): void
    {
        $this->assertSame(['owner', 'seo_manager', 'editor', 'viewer'], Role::values());
    }

    public function test_ability_map_matches_permission_matrix(): void
    {
        $this->assertSame(Role::Viewer, ProjectAccess::ABILITIES['view']);
        $this->assertSame(Role::Editor, ProjectAccess::ABILITIES['edit']);
        $this->assertSame(Role::SeoManager, ProjectAccess::ABILITIES['manage']);
        $this->assertSame(Role::SeoManager, ProjectAccess::ABILITIES['approve']);
        $this->assertSame(Role::Owner, ProjectAccess::ABILITIES['administer']);
        $this->assertSame(Role::Owner, ProjectAccess::ABILITIES['manageMembers']);
        $this->assertSame(Role::Owner, ProjectAccess::ABILITIES['viewAuditLog']);
    }

    public function test_invitation_token_hash_is_deterministic_and_not_plaintext(): void
    {
        $hash = ProjectInvitation::hashToken('abc');

        $this->assertSame(hash('sha256', 'abc'), $hash);
        $this->assertNotSame('abc', $hash);
        $this->assertSame(64, strlen($hash));
    }

    public function test_invitation_pending_state_follows_expiry_acceptance_and_revocation(): void
    {
        Carbon::setTestNow('2026-05-01 12:00:00');
        $invitation = new ProjectInvitation(['expires_at' => Carbon::now()->addDay()]);
        $invitation->expires_at = Carbon::now()->addDay();
        $this->assertTrue($invitation->isPending());

        $invitation->expires_at = Carbon::now()->subSecond();
        $this->assertFalse($invitation->isPending(), 'expired');

        $invitation->expires_at = Carbon::now()->addDay();
        $invitation->accepted_at = Carbon::now();
        $this->assertFalse($invitation->isPending(), 'accepted');

        $invitation->accepted_at = null;
        $invitation->revoked_at = Carbon::now();
        $this->assertFalse($invitation->isPending(), 'revoked');
        Carbon::setTestNow();
    }
}
