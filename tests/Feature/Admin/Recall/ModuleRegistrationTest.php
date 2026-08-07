<?php

namespace Tests\Feature\Admin\Recall;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class ModuleRegistrationTest extends TestCase
{
    public function test_recall_reporting_module_is_registered(): void
    {
        $module = ModuleRegistry::get('recall_reporting');

        $this->assertNotNull($module);
        $this->assertSame('Recall Reporting', $module->name);
        $this->assertFalse($module->defaultInstall);
        $this->assertSame(['*'], $module->defaultSectors);

        // `permissions` lives in raw config (not on the Module struct)
        $perms = config('modules.recall_reporting.permissions', []);
        $this->assertContains('recall.notices.manage', $perms);
    }

    public function test_recall_config_has_audience_scope_constants(): void
    {
        $this->assertSame('registered',   config('recall.audience_scopes.registered'));
        $this->assertSame('members_only', config('recall.audience_scopes.members_only'));
    }
}
