<?php

namespace Tests\Unit;

use App\Enums\Role;
use PHPUnit\Framework\TestCase;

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

    public function test_values_match_database_strings(): void
    {
        $this->assertSame(['owner', 'seo_manager', 'editor', 'viewer'], Role::values());
    }
}
