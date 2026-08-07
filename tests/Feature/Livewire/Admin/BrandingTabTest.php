<?php

namespace Tests\Feature\Livewire\Admin;

use App\Livewire\Admin\Settings\BrandingTab;
use App\Models\Tenant;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BrandingTabTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
        $this->wipeTenantStorage();
    }

    protected function tearDown(): void
    {
        $this->wipeTenantStorage();
        parent::tearDown();
    }

    private function wipeTenantStorage(): void
    {
        $base = storage_path('app');
        if (! is_dir($base)) return;
        foreach (glob($base . '/tenant*', GLOB_ONLYDIR) ?: [] as $dir) {
            $rii = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($rii as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($dir);
        }
    }

    public function test_logo_upload_writes_via_putTracked(): void
    {
        $t = Tenant::create([
            'id' => '16161616-1616-1616-1616-161616161616',
            'name' => 'B', 'slug' => 'b',
            'admin_email' => 'a@b.test', 'admin_name' => 'B Admin',
        ]);
        $t->setInternal('db_name', 'lak_101')->save();

        tenancy()->initialize($t->fresh());
        try {
            Livewire::test(BrandingTab::class)
                ->set('logo', UploadedFile::fake()->image('logo.png', 32, 32))
                ->call('saveLogo')
                ->assertHasNoErrors()
                ->assertDispatched('notify', type: 'success');

            $this->assertTrue(Storage::disk('public')->exists(TenantPaths::brandingLogo()));
        } finally {
            tenancy()->end();
        }
    }
}
