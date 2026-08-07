<?php

namespace Tests\Feature\Modules\Professionals;

use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Location reference-data cascade — shared by the membership AND professionals
 * apply forms. These endpoints are public and NOT gated by module:professionals.
 */
class ApiLocationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);
    }

    /** @return array{0: Province, 1: District, 2: District, 3: LocalLevel} */
    private function seedTree(): array
    {
        $bagmati = Province::create(['name_en' => 'Bagmati', 'name_ne' => 'बागमती', 'is_active' => true]);
        $gandaki = Province::create(['name_en' => 'Gandaki', 'name_ne' => 'गण्डकी', 'is_active' => true]);

        $kathmandu = District::create(['province_id' => $bagmati->id, 'name_en' => 'Kathmandu', 'name_ne' => 'काठमाडौं', 'code' => 'KTM', 'is_active' => true]);
        $lalitpur = District::create(['province_id' => $bagmati->id, 'name_en' => 'Lalitpur', 'name_ne' => 'ललितपुर', 'code' => 'LTP', 'is_active' => true]);
        // A district in a different province — must NOT leak into Bagmati results.
        District::create(['province_id' => $gandaki->id, 'name_en' => 'Kaski', 'name_ne' => 'कास्की', 'code' => 'KSK', 'is_active' => true]);

        $ktmMetro = LocalLevel::create(['district_id' => $kathmandu->id, 'name_en' => 'Kathmandu Metropolitan', 'name_ne' => 'काठमाडौं महानगर', 'type' => 'metropolitan', 'is_active' => true]);
        LocalLevel::create(['district_id' => $kathmandu->id, 'name_en' => 'Budhanilkantha', 'name_ne' => 'बुढानिलकण्ठ', 'type' => 'municipality', 'is_active' => true]);

        return [$bagmati, $kathmandu, $lalitpur, $ktmMetro];
    }

    public function test_provinces_returns_envelope_with_count(): void
    {
        $this->seedTree();

        $this->getJson('/api/v1/locations/provinces')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['items' => [['id', 'name_en', 'name_ne']]],
                'meta' => ['count'],
                'error',
            ])
            ->assertJsonPath('meta.count', 2)
            ->assertJsonPath('error', null);
    }

    public function test_provinces_search_filters_by_name(): void
    {
        $this->seedTree();

        $res = $this->getJson('/api/v1/locations/provinces?q=Gan')->assertOk();
        $res->assertJsonPath('meta.count', 1);
        $this->assertSame('Gandaki', $res->json('data.items.0.name_en'));
    }

    public function test_provinces_search_matches_nepali_name(): void
    {
        $this->seedTree();

        $this->getJson('/api/v1/locations/provinces?q=बागमती')
            ->assertOk()
            ->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.items.0.name_en', 'Bagmati');
    }

    public function test_districts_require_province_and_are_scoped_to_it(): void
    {
        [$bagmati] = $this->seedTree();

        // Missing province_id → 422
        $this->getJson('/api/v1/locations/districts')->assertStatus(422);

        $res = $this->getJson('/api/v1/locations/districts?province_id='.$bagmati->id)->assertOk();
        // Only the two Bagmati districts, not Kaski (Gandaki).
        $res->assertJsonPath('meta.count', 2);
        $names = collect($res->json('data.items'))->pluck('name_en')->all();
        $this->assertEqualsCanonicalizing(['Kathmandu', 'Lalitpur'], $names);
    }

    public function test_districts_search_filters_within_province(): void
    {
        [$bagmati] = $this->seedTree();

        $res = $this->getJson('/api/v1/locations/districts?province_id='.$bagmati->id.'&q=Lalit')->assertOk();
        $res->assertJsonPath('meta.count', 1);
        $this->assertSame('Lalitpur', $res->json('data.items.0.name_en'));
    }

    public function test_local_levels_require_district_and_are_scoped_and_searchable(): void
    {
        [, $kathmandu] = $this->seedTree();

        $this->getJson('/api/v1/locations/local-levels')->assertStatus(422);

        $all = $this->getJson('/api/v1/locations/local-levels?district_id='.$kathmandu->id)->assertOk();
        $all->assertJsonPath('meta.count', 2)
            ->assertJsonStructure(['data' => ['items' => [['id', 'district_id', 'name_en', 'name_ne', 'type']]]]);

        $filtered = $this->getJson('/api/v1/locations/local-levels?district_id='.$kathmandu->id.'&q=Budha')->assertOk();
        $filtered->assertJsonPath('meta.count', 1)
            ->assertJsonPath('data.items.0.name_en', 'Budhanilkantha');
    }
}
