<?php

namespace Tests\Feature\Superadmin\Apis;

use App\Models\ApiEndpoint;
use Database\Seeders\ApiEndpointDescriptionsSeeder;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

class ApiEndpointDescriptionsSeederTest extends TestCase
{
    use RefreshTwoDatabases;

    public function test_seeder_populates_known_endpoint(): void
    {
        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members',
            'tag' => 'Members',
            'middleware' => ['auth:sanctum'],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        (new ApiEndpointDescriptionsSeeder())->run();

        $fresh = $endpoint->fresh();
        $this->assertNotNull($fresh->description);
        $this->assertStringContainsString('<!-- auto-seeded -->', $fresh->description);
        $this->assertStringContainsString('List members', $fresh->description);
    }

    public function test_seeder_does_not_overwrite_human_edits(): void
    {
        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members',
            'tag' => 'Members',
            'middleware' => ['auth:sanctum'],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
            'description' => 'Hand-written by Roshan.',
        ]);

        (new ApiEndpointDescriptionsSeeder())->run();

        $this->assertSame('Hand-written by Roshan.', $endpoint->fresh()->description);
    }

    public function test_seeder_replaces_previously_auto_seeded_descriptions(): void
    {
        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/members',
            'tag' => 'Members',
            'middleware' => ['auth:sanctum'],
            'auth_required' => true,
            'path_params' => [],
            'last_synced_at' => now(),
            'description' => "<!-- auto-seeded -->\n\nStale description from a previous run.",
        ]);

        (new ApiEndpointDescriptionsSeeder())->run();

        $fresh = $endpoint->fresh();
        $this->assertStringContainsString('<!-- auto-seeded -->', $fresh->description);
        $this->assertStringNotContainsString('Stale description', $fresh->description);
        $this->assertStringContainsString('List members', $fresh->description);
    }

    public function test_seeder_skips_endpoints_with_no_match(): void
    {
        // Endpoint not present in the descriptions array — should remain untouched.
        $endpoint = ApiEndpoint::create([
            'method' => 'GET',
            'uri' => 'api/v1/some/unknown/route',
            'tag' => 'Misc',
            'middleware' => [],
            'auth_required' => false,
            'path_params' => [],
            'last_synced_at' => now(),
        ]);

        (new ApiEndpointDescriptionsSeeder())->run();

        $this->assertNull($endpoint->fresh()->description);
    }
}
