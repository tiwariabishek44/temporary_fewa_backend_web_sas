<?php

namespace Tests\Feature\SubOrgs;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class SuborgsModuleRegisteredTest extends TestCase
{
    public function test_suborgs_module_exists_and_is_off_by_default(): void
    {
        $module = ModuleRegistry::all()->firstWhere('key', 'suborgs');

        $this->assertNotNull($module, 'suborgs module must be registered');
        $this->assertFalse($module->defaultInstall, 'suborgs must be default_install=false');
    }

    public function test_module_vo_exposes_suborg_capable_flag(): void
    {
        $members = ModuleRegistry::all()->firstWhere('key', 'members');
        // members is not suborg_capable in P0 (added in P2); default must be false
        $this->assertFalse($members->suborgCapable());
    }
}
