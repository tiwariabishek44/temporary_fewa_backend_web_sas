<?php

namespace Tests\Feature\Tenancy;

use App\Models\Sector;
use App\Models\Tenant;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Queue;
use Stancl\JobPipeline\JobPipeline;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class TenantCreatedQueuesPipelineTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_created_pushes_pipeline_to_queue(): void
    {
        $this->seed(SectorSeeder::class);
        Queue::fake();

        Tenant::create([
            'id' => 'queuepipe', 'name' => 'QP', 'slug' => 'queuepipe',
            'admin_email' => 'a@b.com', 'admin_name' => 'A',
            'sector_id' => Sector::first()->id, 'status' => 'provisioning',
        ]);

        // shouldBeQueued(true) → the JobPipeline wrapping CreateDatabase →
        // MigrateDatabase → SeedDatabase is queued instead of executed inline.
        Queue::assertPushed(JobPipeline::class);
    }
}
