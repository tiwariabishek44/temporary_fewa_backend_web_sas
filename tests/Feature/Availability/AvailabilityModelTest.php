<?php

namespace Tests\Feature\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilityNetworkField;
use App\Models\AvailabilitySubmission;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_network_uses_slug_route_key_and_has_fields_relation(): void
    {
        $network = AvailabilityNetwork::factory()->create(['slug' => 'rabies-vaccine']);
        AvailabilityNetworkField::factory()->count(2)->create(['network_id' => $network->id]);

        $this->assertSame('slug', (new AvailabilityNetwork)->getRouteKeyName());
        $this->assertCount(2, $network->fresh()->fields);
    }

    public function test_unique_slug_appends_incrementing_suffix(): void
    {
        AvailabilityNetwork::factory()->create(['slug' => 'rabies-vaccine']);

        $this->assertSame('rabies-vaccine-2', AvailabilityNetwork::uniqueSlug('Rabies Vaccine'));
    }

    public function test_submission_json_casts_round_trip(): void
    {
        $network = AvailabilityNetwork::factory()->create();
        $sub = AvailabilitySubmission::factory()->create([
            'network_id' => $network->id,
            'custom_fields' => ['stock_note_en' => 'Two vials'],
            'is_available' => true,
        ]);

        $fresh = $sub->fresh();
        $this->assertSame('Two vials', $fresh->custom_fields['stock_note_en']);
        $this->assertTrue($fresh->is_available);
    }
}
