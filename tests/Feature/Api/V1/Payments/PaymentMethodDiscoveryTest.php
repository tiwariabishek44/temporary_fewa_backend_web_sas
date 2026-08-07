<?php

namespace Tests\Feature\Api\V1\Payments;

use App\Models\PaymentMethod;
use App\Models\PaymentMethodAccount;
use App\Models\User;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentMethodDiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_receives_active_payment_methods(): void
    {
        Storage::fake('public');

        $user = User::factory()->create();

        $method = PaymentMethod::query()->create([
            'code' => 'manual-slip',
            'driver' => PaymentMethod::DRIVER_MANUAL_SLIP,
            'name_en' => 'Manual bank deposit',
            'name_ne' => 'म्यानुअल बैंक जम्मा',
            'instructions_en' => 'Upload the deposit slip after payment.',
            'instructions_ne' => 'भुक्तानी पछि जम्मा स्लिप अपलोड गर्नुहोस्।',
            'is_active' => true,
            'is_default' => true,
            'sort_order' => 1,
        ]);

        PaymentMethodAccount::query()->create([
            'payment_method_id' => $method->id,
            'label' => 'Bank Transfer',
            'account_name_en' => 'Fewa OMS',
            'account_name_ne' => 'मदिरा संघ',
            'account_number' => '00123456789',
            'bank_name_en' => 'Sample Bank',
            'bank_name_ne' => 'नमुना बैंक',
            'branch_en' => 'Kathmandu',
            'branch_ne' => 'काठमाडौँ',
            'instructions_en' => 'Reference: membership ID',
            'instructions_ne' => 'सन्दर्भ: सदस्यता आईडी',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/payment-methods?lang=ne');

        $response->assertOk()
            ->assertJsonPath('data.items.0.code', 'manual-slip')
            ->assertJsonPath('data.items.0.accounts.0.bank_name', 'नमुना बैंक');
    }
}
