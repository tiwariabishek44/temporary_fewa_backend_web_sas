<?php

namespace Tests\Feature\Activities;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class ActivitiesModuleRegistrationTest extends TestCase
{
    public function test_activities_module_is_registered(): void
    {
        $this->assertTrue(ModuleRegistry::exists('activities'));
        $this->assertSame('Activities', ModuleRegistry::get('activities')->name);
    }

    public function test_activities_module_declares_permissions(): void
    {
        $perms = config('modules.activities.permissions');
        $this->assertCount(3, $perms);
        $this->assertContains('activities.view', $perms);
        $this->assertContains('activities.manage', $perms);
        $this->assertContains('activities.categories.manage', $perms);
    }
}
