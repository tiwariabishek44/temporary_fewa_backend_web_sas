<?php

namespace Tests\Feature\Tenancy;

use App\Jobs\Tenants\PurgeTenantFiles;
use App\Models\Tenant;
use App\Support\Tenancy\SignedFileToken;
use App\Support\Tenancy\TenantPaths;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantFilesEndToEndTest extends TestCase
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

    public function test_full_lifecycle(): void
    {
        Bus::fake([PurgeTenantFiles::class]);

        // Create — provisioning. Branding colour included so brand_colors checklist hits true.
        $t = Tenant::create([
            'id' => '17171717-1717-1717-1717-171717171717',
            'name' => 'E2E', 'slug' => 'e2e',
            'status' => 'provisioning',
            'admin_email' => 'a@e2e.test',
            'admin_name' => 'E2E Admin',
            'branding' => ['primary_color' => '#abc'],
        ]);
        $t->setInternal('db_name', 'lak_101')->save();
        $t = $t->fresh();

        // 1) Superadmin uploads FCM secret
        $t->setSecret('fcm.service_account_json', '{"x":1}');

        // 2) Tenant admin uploads logo + a private cert
        tenancy()->initialize($t);
        try {
            Storage::disk('public')->putTracked(TenantPaths::brandingLogo(), str_repeat('p', 200));
            Storage::disk('private')->putTracked('certificates/c.pdf', str_repeat('q', 500));
        } finally {
            tenancy()->end();
        }

        // Trigger the observer by saving the tenant once more.
        $t->fresh()->touch();

        // 3) Tenant must have flipped to active (provisioning observer fires on save() during setSecret)
        $t = $t->fresh();
        $this->assertSame('active', $t->status, 'Tenant should auto-activate when checklist completes');

        // 4) Pre-auth public URL helper returns a central-host URL
        $this->assertStringEndsWith(
            "/storage/tenant{$t->id}/branding/logo.png",
            tenant_public_url($t, 'branding/logo.png'),
        );

        // 5) Cross-context signed URL works
        $tok = SignedFileToken::issue($t->id, 'private', 'certificates/c.pdf', ttl: 60);
        $this->get("/files/signed/{$tok}")->assertOk();

        // 6) Quota counted (200 + 500 = 700)
        $this->assertSame(700, (int) $t->fresh()->storage_used_bytes);

        // 7) Deletion dispatches purge
        $t->forceDelete();
        Bus::assertDispatched(PurgeTenantFiles::class, fn ($j) => $j->tenantId === $t->id);
    }
}
