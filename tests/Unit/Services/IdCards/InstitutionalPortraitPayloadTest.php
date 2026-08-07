<?php

namespace Tests\Unit\Services\IdCards;

use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Province;
use App\Models\User;
use App\Services\IdCards\IssueService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * buildMemberPayload() (via the public buildPayloadForRecipient) must surface
 * the fields the institutional-portrait layout consumes: org identity,
 * bilingual membership type, and a composed structured address.
 */
class InstitutionalPortraitPayloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'settings.defaults.org.name_en' => 'Rolpali Sewa Samaj',
            'settings.defaults.org.name_ne' => 'रोल्पाली सेवा समाज',
        ]);
    }

    public function test_payload_includes_org_and_bilingual_membership_type(): void
    {
        $type = MembershipType::factory()->create([
            'name_en' => 'General Member',
            'name_ne' => 'साधारण सदस्य',
        ]);
        $member = Member::factory()->create(['membership_type_id' => $type->id]);

        $payload = app(IssueService::class)->buildPayloadForRecipient('member', $member->id);

        $this->assertSame('Rolpali Sewa Samaj', $payload['org_name']);
        $this->assertSame('रोल्पाली सेवा समाज', $payload['org_name_ne']);
        $this->assertSame('General Member', $payload['membership_type']);
        $this->assertSame('साधारण सदस्य', $payload['membership_type_ne']);
    }

    public function test_address_prefers_composed_structured_location(): void
    {
        $province = Province::create(['name_en' => 'Lumbini Province', 'name_ne' => 'लुम्बिनी प्रदेश']);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Rolpa', 'name_ne' => 'रोल्पा']);
        $local = LocalLevel::create(['district_id' => $district->id, 'name_en' => 'Runtigadhi', 'name_ne' => 'रुन्टीगढी']);

        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'province_id' => $province->id,
            'district_id' => $district->id,
            'local_level_id' => $local->id,
        ]);

        $payload = app(IssueService::class)->buildPayloadForRecipient('member', $member->id);

        $this->assertSame('Runtigadhi, Rolpa, Lumbini Province', $payload['address']);
    }

    public function test_address_is_blank_without_structured_location(): void
    {
        // The free-text `users.user_address` fallback died with the legacy store
        // columns: {{address}} is now composed purely from the member's
        // structured location, and is blank when there is none.
        $user = User::factory()->create();
        $member = Member::factory()->create([
            'user_id' => $user->id,
            'province_id' => null,
            'district_id' => null,
            'local_level_id' => null,
        ]);

        $payload = app(IssueService::class)->buildPayloadForRecipient('member', $member->id);

        $this->assertSame('', $payload['address']);
    }
}
