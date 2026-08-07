<?php

namespace Tests\Feature\PriceList;

use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

class PriceListModuleRegistrationTest extends TestCase
{
    public function test_price_list_module_is_registered(): void
    {
        $this->assertTrue(ModuleRegistry::exists('price_list'));
        $this->assertSame('Price List', ModuleRegistry::get('price_list')->name);
    }

    public function test_price_list_module_declares_permissions(): void
    {
        $perms = config('modules.price_list.permissions');
        $this->assertCount(3, $perms);
        $this->assertContains('price_list.view', $perms);
        $this->assertContains('price_list.manage', $perms);
        $this->assertContains('price_list.categories.manage', $perms);
    }

    public function test_price_list_module_has_null_plan_capability(): void
    {
        $this->assertNull(config('modules.price_list.plan_capability'));
    }

    public function test_price_list_module_targets_trade_sector(): void
    {
        $sectors = config('modules.price_list.default_sectors');
        $this->assertContains('trade', $sectors);
    }

    public function test_price_list_module_is_not_default_install(): void
    {
        $this->assertFalse(config('modules.price_list.default_install'));
    }
}
