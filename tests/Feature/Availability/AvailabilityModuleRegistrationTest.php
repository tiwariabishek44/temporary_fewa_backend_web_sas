<?php

namespace Tests\Feature\Availability;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class AvailabilityModuleRegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
    }

    public function test_module_is_registered_with_expected_shape(): void
    {
        $module = ModuleRegistry::get('availability_networks');

        $this->assertNotNull($module, 'availability_networks must be in config/modules.php');
        $this->assertSame('Content', $module->category);
        $this->assertFalse($module->defaultInstall);
        $this->assertNull($module->planCapability);

        // NOTE: App\Support\Modules\Module has no `permissions` accessor (confirmed
        // by reading app/Support/Modules/Module.php — its constructor only exposes
        // key/name/description/icon/color/category/version/defaultSectors/
        // defaultInstall/requires/planCapability/onlyTenants/suborgCapable).
        // Permissions live only in the raw manifest array. This matches the
        // established precedent in tests/Feature/Modules/ProductListings/
        // ModuleRegistrationTest.php and tests/Feature/Modules/TrainingModuleRegistryTest.php,
        // which both assert permissions off config('modules') directly rather than
        // off a Module object accessor.
        $entry = config('modules')['availability_networks'];
        $this->assertEqualsCanonicalizing(
            ['availability.view', 'availability.manage', 'availability.moderate'],
            $entry['permissions'],
        );
    }
}
