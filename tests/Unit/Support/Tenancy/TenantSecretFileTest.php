<?php

namespace Tests\Unit\Support\Tenancy;

use App\Models\Tenant;
use App\Support\Tenancy\TenantSecretFile;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSecretFileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_materialize_writes_value_to_per_tenant_path_with_0600_perms(): void
    {
        $t = Tenant::create([
            'id' => '33333333-3333-3333-3333-333333333333',
            'name' => 'Mat', 'slug' => 'mat',
            'admin_email' => 'a@m.test', 'admin_name' => 'Mat Admin',
        ]);
        $t->setSecret('fcm.service_account_json', '{"foo":"bar"}');
        tenancy()->initialize($t);

        try {
            $path = TenantSecretFile::materialize('fcm.service_account_json');

            $this->assertFileExists($path);
            $this->assertSame('{"foo":"bar"}', file_get_contents($path));
            $this->assertSame('0600', substr(sprintf('%o', fileperms($path)), -4));
            $this->assertStringContainsString("tenant_runtime/{$t->id}/", $path);
        } finally {
            tenancy()->end();
        }
    }

    public function test_materialize_refreshes_when_tenant_updated(): void
    {
        $t = Tenant::create([
            'id' => '44444444-4444-4444-4444-444444444444',
            'name' => 'Refresh', 'slug' => 'refresh',
            'admin_email' => 'a@r.test', 'admin_name' => 'R Admin',
        ]);
        $t->setSecret('fcm.project_id', 'v1');

        tenancy()->initialize($t);
        $p1 = TenantSecretFile::materialize('fcm.project_id');
        $this->assertSame('v1', file_get_contents($p1));
        tenancy()->end();

        // Sleep 1s to make sure mtime advances on filesystems with 1s resolution.
        sleep(1);

        $t->setSecret('fcm.project_id', 'v2');

        tenancy()->initialize($t->fresh());
        try {
            $p2 = TenantSecretFile::materialize('fcm.project_id');
            $this->assertSame('v2', file_get_contents($p2));
        } finally {
            tenancy()->end();
        }
    }
}
