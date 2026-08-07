<?php

namespace Tests\Feature\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AutoActivateOnCompleteTest extends TestCase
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

    public function test_tenant_flips_to_active_when_checklist_completes(): void
    {
        $t = Tenant::create([
            'id' => 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee',
            'name' => 'Auto', 'slug' => 'auto',
            'status' => 'provisioning',
            'admin_email' => 'a@b.test',
            'admin_name' => 'Auto Admin',
            'branding' => ['primary_color' => '#000'],
        ]);
        $t->setInternal('db_name', 'lak_101')->save();
        $t = $t->fresh();

        $t->setSecret('fcm.service_account_json', '{}');

        tenancy()->initialize($t);
        try {
            Storage::disk('public')->put(TenantPaths::brandingLogo(), 'PNG');
        } finally {
            tenancy()->end();
        }

        // Trigger the observer by saving the tenant once more.
        $t->fresh()->touch();

        $this->assertSame('active', $t->fresh()->status);
    }
}
