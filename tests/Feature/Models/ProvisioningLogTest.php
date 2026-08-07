<?php

namespace Tests\Feature\Models;

use App\Models\ProvisioningLog;
use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ProvisioningLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    private function makeTenant(): Tenant
    {
        $this->seed(SectorSeeder::class);
        return Tenant::create([
            'id' => 'acme', 'name' => 'Acme', 'slug' => 'acme',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => Sector::first()->id, 'status' => 'provisioning',
        ]);
    }

    public function test_log_helper_records_started_then_done_with_duration(): void
    {
        $tenant = $this->makeTenant();

        $result = ProvisioningLog::log($tenant->id, 'create_db', function () {
            usleep(50_000); // 50ms
            return ['db_name' => 'tenantacme'];
        });

        $row = ProvisioningLog::where('tenant_id', $tenant->id)->first();
        $this->assertSame('done', $row->status);
        $this->assertGreaterThanOrEqual(50, $row->duration_ms);
        $this->assertSame('tenantacme', $row->metadata['db_name']);
        $this->assertSame(['db_name' => 'tenantacme'], $result);
    }

    public function test_log_helper_records_failed_status_on_throw_and_rethrows(): void
    {
        $tenant = $this->makeTenant();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('boom');

        try {
            ProvisioningLog::log($tenant->id, 'migrate', function () {
                throw new \RuntimeException('boom');
            });
        } finally {
            $row = ProvisioningLog::where('tenant_id', $tenant->id)->first();
            $this->assertSame('failed', $row->status);
            $this->assertStringContainsString('boom', $row->message);
            $this->assertNotNull($row->finished_at);
        }
    }

    public function test_log_skips_already_done_step_and_returns_cached_metadata(): void
    {
        $tenant = $this->makeTenant();

        $callCount = 0;
        $work = function () use (&$callCount) {
            $callCount++;
            return ['db_name' => 'tenantacme'];
        };

        ProvisioningLog::log($tenant->id, 'create_db', $work);
        $second = ProvisioningLog::log($tenant->id, 'create_db', $work);

        $this->assertSame(1, $callCount, 'work closure should not run twice for a done step');
        $this->assertSame(['db_name' => 'tenantacme'], $second);
        $this->assertSame(1, ProvisioningLog::where('tenant_id', $tenant->id)->count(),
            'unique (tenant_id, step) means only one row per step');
    }

    public function test_log_retries_failed_step_in_place(): void
    {
        $tenant = $this->makeTenant();

        try {
            ProvisioningLog::log($tenant->id, 'migrate', function () {
                throw new \RuntimeException('flaky');
            });
        } catch (\RuntimeException) {
            // expected
        }

        $result = ProvisioningLog::log($tenant->id, 'migrate', function () {
            return ['ran_count' => 173];
        });

        $this->assertSame(['ran_count' => 173], $result);

        $rows = ProvisioningLog::where('tenant_id', $tenant->id)->where('step', 'migrate')->get();
        $this->assertCount(1, $rows, 'retry should reuse the row, not insert a new one');
        $this->assertSame('done', $rows->first()->status);
        $this->assertNull($rows->first()->message, 'retry success should clear the prior failure message');
    }

    public function test_close_started_as_failed_handles_orphan_in_flight_rows(): void
    {
        $tenant = $this->makeTenant();

        // Simulate a worker SIGKILL: row is created in 'started' state,
        // but the per-step try/catch never runs (no exception inside PHP).
        ProvisioningLog::create([
            'tenant_id' => $tenant->id,
            'step' => 'migrate',
            'status' => 'started',
            'started_at' => now(),
        ]);

        $closed = ProvisioningLog::closeStartedAsFailed(
            $tenant->id,
            new \Illuminate\Queue\TimeoutExceededException('Job has timed out.')
        );

        $this->assertSame(1, $closed);

        $row = ProvisioningLog::where('tenant_id', $tenant->id)->first();
        $this->assertSame('failed', $row->status);
        $this->assertSame('Job has timed out.', $row->message);
        $this->assertSame(\Illuminate\Queue\TimeoutExceededException::class, $row->metadata['exception']);
    }
}
