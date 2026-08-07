<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\MembershipType;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembershipCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_active_membership_types_with_pricing(): void
    {
        $activeType = MembershipType::factory()->create([
            'is_active' => true,
            'name_en' => 'Regular Member',
            'name_ne' => 'साधारण सदस्य',
            'is_lifetime' => false,
            'default_renewal_charge' => 5000,
            'period_months' => 12,
        ]);

        MembershipType::factory()->create([
            'is_active' => false,
            'name_en' => 'Archived',
        ]);

        $response = $this->getJson('/api/v1/membership/types?lang=en');

        $response->assertOk()
            ->assertJsonPath('data.items.0.name', 'Regular Member')
            ->assertJsonPath('data.items.0.amount_npr', 5000)
            ->assertJsonPath('data.items.0.period_months', 12)
            ->assertJsonPath('data.items.0.is_lifetime', false)
            ->assertJsonMissing(['Archived']);
    }

    public function test_it_returns_single_type_with_localization(): void
    {
        $type = MembershipType::factory()->create([
            'is_active' => true,
            'name_en' => 'Corporate',
            'name_ne' => 'कर्पोरेट सदस्य',
            'description_en' => 'English description',
            'description_ne' => 'नेपाली विवरण',
            'is_lifetime' => true,
            'default_renewal_charge' => 25000,
            'period_months' => 0,
        ]);

        $response = $this->getJson("/api/v1/membership/types/{$type->id}?lang=ne");

        $response->assertOk()
            ->assertJsonPath('data.membership_type.name', 'कर्पोरेट सदस्य')
            ->assertJsonPath('data.membership_type.is_lifetime', true)
            ->assertJsonPath('data.membership_type.amount_npr', 25000)
            ->assertJsonPath('data.membership_type.period_months', 0);
    }
}
