<?php

namespace Tests\Feature\Modules\ProductListings;

use Tests\TestCase;

class ModuleRegistrationTest extends TestCase
{
    public function test_module_is_registered_with_expected_shape(): void
    {
        $modules = config('modules');
        $this->assertArrayHasKey('product_listings', $modules);

        $entry = $modules['product_listings'];
        $this->assertSame(['business_directory'], $entry['requires']);
        $this->assertSame(['*'], $entry['default_sectors']);
        $this->assertFalse($entry['default_install']);
        $this->assertNull($entry['plan_capability']);
        $this->assertEqualsCanonicalizing([
            'product_listings.view', 'product_listings.moderate',
            'product_listings.categories.manage', 'product_listings.settings.manage',
        ], $entry['permissions']);
    }
}
