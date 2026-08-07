<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\Module;
use App\Support\Modules\ModuleRegistry;
use Tests\TestCase;

/**
 * Verifies that the announcement_banner entry is correctly registered
 * in config/modules.php and returns the expected Module shape.
 */
class AnnouncementBannerModuleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Load the real config/modules.php manifest directly by path relative
        // to this test file, bypassing any basePath ambiguity caused by the
        // shared vendor symlink in this multi-worktree setup.
        // We flush before AND after config override to avoid static-cache
        // pollution from other tests (e.g. ModuleRegistryTest uses a fixture).
        ModuleRegistry::flush();
        /** @var array<string, array<string, mixed>> $manifest */
        $manifest = include dirname(__DIR__, 3).'/config/modules.php';
        config(['modules' => $manifest]);
        ModuleRegistry::flush();
    }

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        parent::tearDown();
    }

    public function test_announcement_banner_module_exists(): void
    {
        $this->assertTrue(ModuleRegistry::exists('announcement_banner'));
    }

    public function test_announcement_banner_module_has_expected_fields(): void
    {
        $module = ModuleRegistry::get('announcement_banner');

        $this->assertInstanceOf(Module::class, $module);
        $this->assertSame('announcement_banner', $module->key);
        $this->assertSame('Announcement Banner', $module->name);
        $this->assertSame('Content', $module->category);
        $this->assertSame('megaphone', $module->icon);
        $this->assertSame('amber', $module->color);
        $this->assertSame('content', $module->planCapability);
        $this->assertFalse($module->defaultInstall);
        $this->assertSame([], $module->requires);
    }

    public function test_announcement_banner_belongs_to_all_sectors(): void
    {
        $module = ModuleRegistry::get('announcement_banner');

        // default_sectors = ['*'] means it belongs to every sector
        $this->assertTrue($module->belongsToSector('cooperative'));
        $this->assertTrue($module->belongsToSector('ngo'));
        $this->assertTrue($module->belongsToSector('tourism'));
        $this->assertTrue($module->belongsToSector('trade'));
    }

    public function test_announcement_banner_has_no_dependents(): void
    {
        $dependents = ModuleRegistry::dependents('announcement_banner');
        $this->assertCount(0, $dependents);
    }
}
