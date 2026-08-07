<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\Tenants\PurgeTenantFiles;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PurgeTenantFilesJobTest extends TestCase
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

    public function test_job_deletes_per_tenant_dirs_and_nulls_secrets(): void
    {
        $t = Tenant::create([
            'id' => 'ffffffff-ffff-ffff-ffff-ffffffffffff',
            'name' => 'P', 'slug' => 'p',
            'admin_email' => 'a@p.test', 'admin_name' => 'P Admin',
        ]);
        $t->setInternal('db_name', 'lak_101')->save();
        $t = $t->fresh();
        $t->setSecret('fcm.project_id', 'x');

        tenancy()->initialize($t);
        try {
            Storage::disk('public')->put('branding/logo.png', 'PNG');
            Storage::disk('private')->put('certificates/c.pdf', 'PDF');
        } finally {
            tenancy()->end();
        }

        (new PurgeTenantFiles($t->id))->handle();

        $tid = $t->id;
        $this->assertFalse(Storage::disk('public')->exists("tenant{$tid}/branding/logo.png"));
        $this->assertFalse(Storage::disk('private')->exists("tenant{$tid}/certificates/c.pdf"));
        $this->assertNull($t->fresh()->getAttribute('secrets'));
    }
}
