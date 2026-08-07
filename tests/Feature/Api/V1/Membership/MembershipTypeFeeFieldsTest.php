<?php

namespace Tests\Feature\Api\V1\Membership;

use App\Models\MembershipType;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The membership catalog API exposes BOTH fees to the mobile app:
 *   - registration_fee : new-member first-term price (replaces first renewal fee)
 *   - renewal_fee      : alias of default_renewal_charge (every subsequent term)
 *   - amount_npr       : unchanged legacy field (= renewal fee)
 */
class MembershipTypeFeeFieldsTest extends TestCase
{
    use RefreshDatabase;

    private function paidType(): MembershipType
    {
        return MembershipType::factory()->create([
            'is_active' => true,
            'name_en' => 'Regular Member',
            'name_ne' => 'साधारण सदस्य',
            'is_lifetime' => false,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 2000,
            'registration_fee' => 500,
            'period_months' => 12,
        ]);
    }

    public function test_types_index_exposes_both_fees_with_envelope_en(): void
    {
        $this->paidType();

        $response = $this->getJson('/api/v1/membership/types?lang=en');

        $response->assertOk()
            ->assertJsonStructure([
                'success',
                'data' => ['items' => [['id', 'registration_fee', 'renewal_fee', 'amount_npr']]],
            ])
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.items.0.registration_fee', 500)
            ->assertJsonPath('data.items.0.renewal_fee', 2000)
            ->assertJsonPath('data.items.0.amount_npr', 2000);
    }

    public function test_types_index_exposes_both_fees_in_nepali_locale(): void
    {
        $this->paidType();

        $response = $this->getJson('/api/v1/membership/types?lang=ne');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.items.0.registration_fee', 500)
            ->assertJsonPath('data.items.0.renewal_fee', 2000);
    }

    public function test_single_type_exposes_both_fees(): void
    {
        $type = $this->paidType();

        $this->getJson("/api/v1/membership/types/{$type->id}?lang=en")
            ->assertOk()
            ->assertJsonPath('data.membership_type.registration_fee', 500)
            ->assertJsonPath('data.membership_type.renewal_fee', 2000);
    }

    public function test_registration_fee_falls_back_to_renewal_charge_when_unset(): void
    {
        MembershipType::factory()->create([
            'is_active' => true,
            'payment_mode' => 'paid',
            'default_renewal_charge' => 1200,
            'registration_fee' => null,
            'period_months' => 12,
        ]);

        $this->getJson('/api/v1/membership/types?lang=en')
            ->assertOk()
            ->assertJsonPath('data.items.0.registration_fee', 1200)
            ->assertJsonPath('data.items.0.renewal_fee', 1200);
    }
}
