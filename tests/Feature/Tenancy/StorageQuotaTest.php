<?php

namespace Tests\Feature\Tenancy;

use App\Exceptions\StorageQuotaExceeded;
use App\Models\Tenant;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class StorageQuotaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
        // Wipe leftover tenant storage dirs from prior runs so putTracked
        // does not get a stale delta of zero when the file already exists.
        $this->purgeTenantStorageDirs();
    }

    protected function tearDown(): void
    {
        $this->purgeTenantStorageDirs();
        parent::tearDown();
    }

    /** Recursively delete every storage/tenant* directory left from previous runs. */
    private function purgeTenantStorageDirs(): void
    {
        $base = storage_path();
        foreach (glob($base . '/tenant*', GLOB_ONLYDIR) as $dir) {
            $this->rrmdir($dir);
        }
    }

    private function rrmdir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new \FilesystemIterator($dir, \FilesystemIterator::SKIP_DOTS) as $item) {
            $item->isDir() ? $this->rrmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    private function tenantWithDb(string $id, string $name, string $slug, array $extra = []): Tenant
    {
        $t = Tenant::create(array_merge([
            'id' => $id, 'name' => $name, 'slug' => $slug,
            'admin_email' => "$slug@test", 'admin_name' => "$name Admin",
        ], $extra));
        $t->setInternal('db_name', 'lak_101')->save();
        return $t->fresh();
    }

    public function test_put_increments_storage_used_bytes(): void
    {
        $t = $this->tenantWithDb('99999999-9999-9999-9999-999999999999', 'Q', 'q');
        tenancy()->initialize($t);
        try {
            Storage::disk('public')->putTracked('branding/logo.png', str_repeat('x', 1024));
        } finally {
            tenancy()->end();
        }
        $this->assertGreaterThanOrEqual(1024, $t->fresh()->storage_used_bytes);
    }

    public function test_delete_decrements_storage_used_bytes(): void
    {
        $t = $this->tenantWithDb('aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa', 'D', 'd');
        tenancy()->initialize($t);
        try {
            Storage::disk('public')->putTracked('a.txt', str_repeat('y', 500));
            Storage::disk('public')->deleteTracked('a.txt');
        } finally {
            tenancy()->end();
        }
        $this->assertSame(0, (int) $t->fresh()->storage_used_bytes);
    }

    public function test_quota_block_when_plan_limit_exceeded(): void
    {
        // quota_override_bytes is a VirtualColumn attribute — pass it at top level
        // so stancl packs it into data->quota_override_bytes and unpacks it on retrieval.
        $t = $this->tenantWithDb(
            'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb', 'L', 'l',
            ['storage_used_bytes' => 0, 'quota_override_bytes' => 100],
        );
        tenancy()->initialize($t);
        try {
            $this->expectException(StorageQuotaExceeded::class);
            Storage::disk('public')->putTracked('big.txt', str_repeat('z', 200));
        } finally {
            tenancy()->end();
        }
    }
}
