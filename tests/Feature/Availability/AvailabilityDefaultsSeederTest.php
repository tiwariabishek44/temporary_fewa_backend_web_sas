<?php

namespace Tests\Feature\Availability;

use App\Models\AvailabilityNetwork;
use App\Services\Availability\AvailabilitySeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityDefaultsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_creates_one_draft_demo_network_with_fields(): void
    {
        (new AvailabilitySeeder)->seed();

        $network = AvailabilityNetwork::query()->first();
        $this->assertNotNull($network);
        $this->assertSame('draft', $network->status);
        $this->assertStringContainsStringIgnoringCase('rabies', $network->title_en);
        $this->assertGreaterThanOrEqual(1, $network->fields()->count());
    }

    public function test_seed_is_first_install_guarded(): void
    {
        (new AvailabilitySeeder)->seed();
        (new AvailabilitySeeder)->seed();

        $this->assertSame(1, AvailabilityNetwork::query()->count());
    }

    public function test_seed_does_not_resurrect_a_soft_deleted_demo_network(): void
    {
        (new AvailabilitySeeder)->seed();
        $network = AvailabilityNetwork::query()->firstOrFail();
        $network->delete(); // soft delete

        (new AvailabilitySeeder)->seed();

        // Guard must count trashed rows: no second network is created.
        $this->assertSame(1, AvailabilityNetwork::withTrashed()->count());
        $this->assertSame(0, AvailabilityNetwork::query()->count()); // still only the soft-deleted one
    }
}
