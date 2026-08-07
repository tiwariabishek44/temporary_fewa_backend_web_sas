<?php

namespace Tests\Unit\Models;

use App\Models\Member;
use App\Models\User;
use Tests\TestCase;

/**
 * Privilege / status columns on User and Member must NOT be mass-assignable.
 * A public Livewire property or API field bound to fill()/create()/update() is
 * attacker-controllable, so a fillable `is_admin` (etc.) is a privilege-
 * escalation path. These are pure model tests — they touch no database, so they
 * run in any environment and pin the exact escalation surface.
 */
class MassAssignmentGuardTest extends TestCase
{
    public function test_user_does_not_mass_assign_privilege_or_status_columns(): void
    {
        $user = (new User)->fill([
            // legitimate, still-fillable value flows through …
            'name' => 'Attacker',
            // … while every privilege / status column is silently dropped.
            'is_admin' => true,
            'is_member' => true,
            'is_active' => false,
            'phone_verified_at' => '2026-01-01 00:00:00',
            'membership_application_status' => 'approved',
        ]);

        $this->assertSame('Attacker', $user->name);

        $this->assertNull($user->is_admin, 'is_admin must NOT be mass-assignable.');
        $this->assertNull($user->is_member, 'is_member must NOT be mass-assignable.');
        $this->assertNull($user->is_active, 'is_active must NOT be mass-assignable.');
        $this->assertNull($user->phone_verified_at, 'phone_verified_at must NOT be mass-assignable.');
        $this->assertNull($user->membership_application_status, 'membership_application_status must NOT be mass-assignable.');

        // forceFill remains the sanctioned path for legitimate writers.
        $user->forceFill(['is_admin' => true]);
        $this->assertTrue((bool) $user->is_admin);
    }

    public function test_member_does_not_mass_assign_identity_or_status_columns(): void
    {
        $member = (new Member)->fill([
            // still-fillable value flows through …
            'user_id' => 5,
            // … while every identity / status column is silently dropped.
            'member_code' => 'HACK-0001',
            'is_active' => false,
            'is_public' => true,
            'created_by_admin_id' => 99,
            'suspended_at' => '2026-01-01 00:00:00',
        ]);

        $this->assertSame(5, $member->user_id);

        $this->assertNull($member->member_code, 'member_code must NOT be mass-assignable.');
        $this->assertNull($member->is_active, 'is_active must NOT be mass-assignable.');
        $this->assertNull($member->is_public, 'is_public must NOT be mass-assignable.');
        $this->assertNull($member->created_by_admin_id, 'created_by_admin_id must NOT be mass-assignable.');
        $this->assertNull($member->suspended_at, 'suspended_at must NOT be mass-assignable.');

        // forceFill remains the sanctioned path for legitimate writers.
        $member->forceFill(['member_code' => '000000123']);
        $this->assertSame('000000123', $member->member_code);
    }
}
