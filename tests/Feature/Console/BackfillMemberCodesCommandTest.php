<?php

namespace Tests\Feature\Console;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipType;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class BackfillMemberCodesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_command_assigns_codes_to_active_members_without_identifiers(): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'org.established_year'],
            ['value_int' => 2010],
        );

        Settings::flushCache();

        $type = MembershipType::factory()->create(['code_numeric' => '66']);

        $member = Member::factory()->create([
            'membership_type_id' => $type->id,
            'member_code' => null,
        ]);

        Membership::withoutEvents(function () use ($member, $type): void {
            Membership::factory()->create([
                'member_id' => $member->id,
                'membership_type_id' => $type->id,
                'status' => 'active',
                'term_start' => now()->setDate(2025, 1, 1),
            ]);
        });

        $this->assertNull($member->fresh()->member_code);

        $this->artisan('members:backfill-codes')
            ->assertExitCode(0);

        $this->assertNotNull($member->fresh()->member_code);
    }
}
