<?php

namespace Tests\Unit\Services\Adr;

use App\Models\Member;
use App\Models\PharmacyDdaInfo;
use App\Services\Adr\PharmacyEligibilityService;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PharmacyEligibilityServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_eligible_when_member_active_and_has_dda_license(): void
    {
        $member = Member::factory()->create(['is_active' => true]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id]);

        $result = (new PharmacyEligibilityService())->check($member);

        $this->assertTrue($result['eligible']);
        $this->assertNull($result['reason_code']);
    }

    public function test_inactive_member_is_not_eligible(): void
    {
        $member = Member::factory()->create(['is_active' => false]);
        PharmacyDdaInfo::factory()->create(['member_id' => $member->id]);

        $result = (new PharmacyEligibilityService())->check($member);

        $this->assertFalse($result['eligible']);
        $this->assertSame('MEMBERSHIP_INACTIVE', $result['reason_code']);
    }

    public function test_member_without_dda_license_is_not_eligible(): void
    {
        $member = Member::factory()->create(['is_active' => true]);

        $result = (new PharmacyEligibilityService())->check($member);

        $this->assertFalse($result['eligible']);
        $this->assertSame('NO_DDA_LICENSE', $result['reason_code']);
    }
}
