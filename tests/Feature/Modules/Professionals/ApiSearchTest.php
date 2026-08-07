<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\AppSetting;
use App\Models\Professional;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class ApiSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.professionals'],
            ['value_bool' => true]
        );
    }

    public function test_search_by_q_matches_name(): void
    {
        Professional::factory()->approved()->create(['full_name' => 'Alice Sharma']);
        Professional::factory()->approved()->create(['full_name' => 'Bob Tamang']);

        $this->getJson('/api/v1/professionals?q=Alice')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.full_name', 'Alice Sharma');
    }

    public function test_search_by_license_exact(): void
    {
        Professional::factory()->approved()->create(['license_number' => 'LIC-AAA']);
        Professional::factory()->approved()->create(['license_number' => 'LIC-BBB']);

        $this->getJson('/api/v1/professionals?q=LIC-AAA')
            ->assertOk()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.license_number', 'LIC-AAA');
    }
}
