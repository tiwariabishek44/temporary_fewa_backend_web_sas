<?php

namespace Tests\Feature\I18n;

use App\Models\FrCampaign;
use App\Services\Fundraiser\FundraiserCampaignService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * P3 hybrid JSON content storage — `fr_campaign_tiers` (bases: label, description).
 * `label_en` is NOT NULL. Mirrors the already-converted parent `fr_campaigns`.
 */
class FrCampaignTierHybridJsonTest extends TestCase
{
    use RefreshDatabase;

    private function campaign(): FrCampaign
    {
        return FrCampaign::create([
            'title' => ['en' => 'Campaign', 'ne' => 'अभियान'],
            'slug' => 'camp-'.uniqid(),
            'status' => FrCampaign::STATUS_ACTIVE,
            'min_donation_npr' => 100,
        ]);
    }

    public function test_json_write_roundtrips_into_generated_columns(): void
    {
        $tier = $this->campaign()->tiers()->create([
            'label' => ['en' => 'Gold', 'ne' => 'सुन', 'ko' => '금'],
            'description' => ['en' => 'Top tier', 'ne' => 'शीर्ष'],
            'amount_npr' => 5000,
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('fr_campaign_tiers', [
            'id' => $tier->id,
            'label_en' => 'Gold',
            'label_ne' => 'सुन',
            'label_ko' => '금',
            'description_en' => 'Top tier',
        ]);

        $fresh = $tier->fresh();
        $this->assertSame('Gold', $fresh->label_en);
        $this->assertSame('금', $fresh->label_ko);
    }

    public function test_legacy_suffix_write_routes_into_json(): void
    {
        $tier = $this->campaign()->tiers()->create([
            'label_en' => 'Silver',
            'label_ne' => 'चाँदी',
            'amount_npr' => 1000,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->assertSame(['en' => 'Silver', 'ne' => 'चाँदी'], $tier->translations('label'));
        $this->assertSame('Silver', $tier->fresh()->label_en);
    }

    public function test_localized_helpers_resolve(): void
    {
        $tier = $this->campaign()->tiers()->create([
            'label' => ['en' => 'Gold', 'ne' => 'सुन'],
            'amount_npr' => 500,
            'sort_order' => 0,
            'is_active' => true,
        ])->fresh();

        $this->assertSame('सुन', $tier->localizedLabel('ne'));
        $this->assertSame('Gold', $tier->localizedLabel('en'));
    }

    public function test_sync_tiers_writes_json_bases_and_preserves_ko(): void
    {
        $campaign = $this->campaign();
        $service = app(FundraiserCampaignService::class);

        // Create via the service (the admin-form write path).
        $service->syncTiers($campaign, [
            ['label_en' => 'Bronze', 'label_ne' => 'कांस्य', 'label_ko' => '동', 'amount_npr' => 200, 'is_active' => true],
        ]);

        $tier = $campaign->tiers()->first();
        $this->assertSame('Bronze', $tier->label_en);
        $this->assertSame('कांस्य', $tier->label_ne);
        $this->assertSame('동', $tier->label_ko);

        // Update via the service WITHOUT a ko value (koActive off): ko preserved.
        $service->syncTiers($campaign, [
            ['id' => $tier->id, 'label_en' => 'Bronze+', 'label_ne' => 'कांस्य', 'amount_npr' => 250, 'is_active' => true],
        ]);

        $tier = $tier->fresh();
        $this->assertSame('Bronze+', $tier->label_en);
        $this->assertSame('동', $tier->label_ko, 'ko value must be preserved across an update without ko input');
    }

    public function test_not_null_label_without_en_throws(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/is NOT NULL and requires a non-empty "en"/');

        $this->campaign()->tiers()->create([
            'label' => ['ne' => 'लेबल मात्र'],
            'amount_npr' => 100,
            'sort_order' => 0,
            'is_active' => true,
        ]);
    }

    public function test_migration_produced_generated_columns(): void
    {
        $generated = collect(DB::select(
            "SELECT COLUMN_NAME, EXTRA FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fr_campaign_tiers'
               AND EXTRA LIKE '%GENERATED%'"
        ))->pluck('EXTRA', 'COLUMN_NAME');

        foreach (['label_en', 'label_ne', 'label_ko', 'description_en', 'description_ne', 'description_ko'] as $col) {
            $this->assertArrayHasKey($col, $generated->toArray());
            $this->assertStringContainsString('STORED GENERATED', $generated[$col]);
        }
    }
}
