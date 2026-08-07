<?php

namespace Tests\Unit\Models;

use App\Models\Tenant;
use App\Models\TenantSecretAudit;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantSecretAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);
    }

    public function test_log_writes_a_row_with_hashed_values(): void
    {
        $tenant = Tenant::create([
            'id' => '11111111-1111-1111-1111-111111111111',
            'name' => 'Acme',
            'slug' => 'acme',
            'admin_email' => 'admin@acme.test',
            'admin_name' => 'Acme Admin',
        ]);

        $row = TenantSecretAudit::log(
            tenant: $tenant,
            key: 'fcm.service_account_json',
            action: 'create',
            actorId: 42,
            actorType: 'superadmin',
            valueBefore: null,
            valueAfter: '{"key":"value"}',
            ip: '127.0.0.1',
            userAgent: 'PHPUnit',
        );

        $this->assertNotNull($row->id);
        $this->assertSame($tenant->id, $row->tenant_id);
        $this->assertSame('fcm.service_account_json', $row->secret_key);
        $this->assertSame('create', $row->action);
        $this->assertNull($row->sha256_before);
        $this->assertSame(hash('sha256', '{"key":"value"}'), $row->sha256_after);
    }
}
