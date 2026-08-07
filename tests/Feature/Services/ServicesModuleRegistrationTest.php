<?php

namespace Tests\Feature\Services;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class ServicesModuleRegistrationTest extends TestCase
{
    public function test_services_module_is_registered(): void
    {
        $this->assertTrue(ModuleRegistry::exists('services'));
        $mod = ModuleRegistry::get('services');
        $this->assertSame('Services', $mod->name);
    }

    public function test_services_module_config_has_permissions(): void
    {
        $perms = config('modules.services.permissions');
        $this->assertContains('services.view', $perms);
        $this->assertContains('services.manage', $perms);
        $this->assertContains('services.categories.manage', $perms);
        $this->assertContains('services.fields.manage', $perms);
    }
}
