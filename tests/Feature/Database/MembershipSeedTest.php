<?php

namespace Tests\Feature\Database;

use App\Models\Member;
use App\Models\MembershipType;
use Database\Seeders\MembershipSeed;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class MembershipSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_membership_seed_creates_types_and_member(): void
    {
        $this->seed(MembershipSeed::class);

        $this->assertSame(3, MembershipType::count());

        $this->assertGreaterThanOrEqual(4, Member::count());

        $manualMember = Member::query()->where('account_source', 'admin_manual')->first();
        $this->assertNotNull($manualMember);
        $this->assertTrue($manualMember->is_active);

        $this->assertDatabaseHas('membership_requests', [
            'created_by_admin_id' => $manualMember->created_by_admin_id,
            'submitted_via' => 'admin_manual',
        ]);
    }
}
