<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\ModuleRegistry;
use App\Support\Modules\Module;
use Tests\TestCase;

class ModuleRegistryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Support\Modules\ModuleRegistry::flush();
        config(['modules' => [
            'cms_pages' => [
                'name' => 'CMS Pages',
                'default_sectors' => ['*'],
                'default_install' => true,
                'plan_capability' => 'content',
            ],
            'legal_documents' => [
                'name' => 'Legal Documents',
                'default_sectors' => ['cooperative', 'ngo'],
                'default_install' => false,
                'plan_capability' => 'documents',
            ],
            'fund_raiser' => [
                'name' => 'Fund Raiser',
                'default_sectors' => ['cooperative', 'ngo'],
                'default_install' => false,
                'requires' => ['payments'],
            ],
            'payments' => [
                'name' => 'Payments',
                'default_sectors' => ['*'],
                'default_install' => true,
            ],
        ]]);
    }

    public function test_all_returns_module_instances(): void
    {
        $all = ModuleRegistry::all();
        $this->assertCount(4, $all);
        $this->assertInstanceOf(Module::class, $all->first());
        $this->assertSame('cms_pages', $all->first()->key);
    }

    public function test_get_returns_one_or_null(): void
    {
        $this->assertSame('CMS Pages', ModuleRegistry::get('cms_pages')->name);
        $this->assertNull(ModuleRegistry::get('does_not_exist'));
    }

    public function test_exists_is_truthy_check(): void
    {
        $this->assertTrue(ModuleRegistry::exists('cms_pages'));
        $this->assertFalse(ModuleRegistry::exists('does_not_exist'));
    }

    public function test_for_sector_includes_wildcards_and_explicit(): void
    {
        $coop = ModuleRegistry::forSector('cooperative')->pluck('key')->all();
        sort($coop);
        $this->assertSame(['cms_pages', 'fund_raiser', 'legal_documents', 'payments'], $coop);

        $tourism = ModuleRegistry::forSector('tourism')->pluck('key')->all();
        sort($tourism);
        $this->assertSame(['cms_pages', 'payments'], $tourism);
    }

    public function test_dependents_returns_modules_that_require_target(): void
    {
        $dependents = ModuleRegistry::dependents('payments')->pluck('key')->all();
        $this->assertSame(['fund_raiser'], $dependents);
        $this->assertCount(0, ModuleRegistry::dependents('cms_pages'));
    }
}
