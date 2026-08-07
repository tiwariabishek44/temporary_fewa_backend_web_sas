<?php

namespace Tests\Feature\Remittance;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class RemittanceModuleRegistrationTest extends TestCase
{
    public function test_remittance_module_is_registered(): void
    {
        $this->assertTrue(ModuleRegistry::exists('remittance'));
        $mod = ModuleRegistry::get('remittance');
        $this->assertSame('Remittance Services', $mod->name);
    }

    public function test_remittance_module_config_has_permissions(): void
    {
        $perms = config('modules.remittance.permissions');
        $this->assertContains('remittance.view', $perms);
        $this->assertContains('remittance.manage', $perms);
        $this->assertContains('remittance.fields.manage', $perms);
    }

    public function test_remittance_is_not_plan_gated(): void
    {
        // null plan_capability so unbilled tenants are not 403'd.
        $this->assertNull(config('modules.remittance.plan_capability'));
    }
}
