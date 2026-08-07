<?php

namespace Tests\Unit\Services;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Services\Membership\MemberCodeService;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MemberCodeServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        AppSetting::query()->updateOrCreate(
            ['key' => 'org.established_year'],
            ['value_int' => 2000],
        );

        Settings::flushCache();
    }

    public function test_generates_code_when_membership_activates(): void
    {
        $service = app(MemberCodeService::class);

        $type = MembershipType::factory()->create(['code_numeric' => '11']);

        $member = Member::factory()->create([
            'membership_type_id' => $type->id,
            'member_code' => null,
            'is_active' => true,
        ]);

        $membership = Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'term_start' => now()->setDate(2025, 1, 1),
            'term_end' => now()->setDate(2025, 12, 31),
            'status' => 'pending',
        ]);

        $this->assertNull($member->fresh()->member_code);

        $membership->forceFill(['status' => 'active'])->save();
        $service->ensureCode($membership->fresh());

        $member->refresh();

        $this->assertSame('112500001', $member->member_code);
    }

    public function test_sequences_increment_per_type_and_year(): void
    {
        $service = app(MemberCodeService::class);

        $type = MembershipType::factory()->create(['code_numeric' => '22']);

        $firstMember = Member::factory()->create([
            'membership_type_id' => $type->id,
            'member_code' => null,
        ]);

        $secondMember = Member::factory()->create([
            'membership_type_id' => $type->id,
            'member_code' => null,
        ]);

        $firstMembership = Membership::factory()->create([
            'member_id' => $firstMember->id,
            'membership_type_id' => $type->id,
            'term_start' => now()->setDate(2024, 6, 1),
            'status' => 'active',
        ]);

        $secondMembership = Membership::factory()->create([
            'member_id' => $secondMember->id,
            'membership_type_id' => $type->id,
            'term_start' => now()->setDate(2024, 7, 1),
            'status' => 'active',
        ]);

        $service->ensureCode($firstMembership);
        $service->ensureCode($secondMembership);

        $this->assertSame('222400001', $firstMember->fresh()->member_code);
        $this->assertSame('222400002', $secondMember->fresh()->member_code);
    }
}
