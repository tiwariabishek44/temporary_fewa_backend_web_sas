<?php

namespace Tests\Feature\Seeders;

use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class RolesAndPermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_expected_permissions_and_role_assignments(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $expectedPermissions = [
            'membership.term.activate',
            'membership.suspend',
            'membership.unsuspend',
            'membership.plan.manage',
            'membership.renewals.view',
            'documents.review',
            'documents.type.manage',
            'invoice.issue',
            'payment.verify',
            'banners.manage',
            'downloads.manage',
            'settings.manage',
        ];

        foreach ($expectedPermissions as $permission) {
            $this->assertDatabaseHas('permissions', ['name' => $permission]);
        }

        $membershipOfficer = Role::query()
            ->where('name', 'membership_officer')
            ->with('permissions')
            ->firstOrFail();

        $this->assertTrue(
            $membershipOfficer->permissions->pluck('name')->contains('membership.term.activate'),
            'Membership officer is missing membership.term.activate permission.'
        );
        $this->assertTrue(
            $membershipOfficer->permissions->pluck('name')->contains('invoice.issue'),
            'Membership officer is missing invoice.issue permission.'
        );
        $this->assertTrue(
            $membershipOfficer->permissions->pluck('name')->contains('membership.renewals.view'),
            'Membership officer is missing membership.renewals.view permission.'
        );

        $settingsManager = Role::query()
            ->where('name', 'settings_manager')
            ->with('permissions')
            ->firstOrFail();

        $this->assertTrue(
            $settingsManager->permissions->pluck('name')->contains('settings.manage'),
            'Settings manager is missing settings.manage permission.'
        );
        $this->assertTrue(
            $settingsManager->permissions->pluck('name')->contains('documents.type.manage'),
            'Settings manager is missing documents.type.manage permission.'
        );

        $boardEditor = Role::query()
            ->where('name', 'board_editor')
            ->with('permissions')
            ->firstOrFail();

        $this->assertTrue(
            $boardEditor->permissions->pluck('name')->contains('downloads.manage'),
            'Board editor is missing downloads.manage permission.'
        );
        $this->assertTrue(
            $boardEditor->permissions->pluck('name')->contains('banners.manage'),
            'Board editor is missing banners.manage permission.'
        );
    }

    public function test_id_cards_design_is_not_granted_to_any_tenant_role_but_generate_is(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        // The permission itself must remain defined (tenant designer authorize
        // guard + potential superadmin flows reference it).
        $this->assertDatabaseHas('permissions', ['name' => 'id_cards.design']);

        // Design is assigned centrally by the platform superadmin, so NO tenant
        // admin role — including the tenant "superadmin" owner — may have it.
        foreach (Role::query()->with('permissions')->get() as $role) {
            $names = $role->permissions->pluck('name');

            $this->assertFalse(
                $names->contains('id_cards.design'),
                "Tenant role [{$role->name}] must not be granted id_cards.design."
            );
        }

        // Card ISSUANCE stays with the roles that had it (members still get cards).
        $superadmin = Role::query()->where('name', 'superadmin')->with('permissions')->firstOrFail();
        $membershipOfficer = Role::query()->where('name', 'membership_officer')->with('permissions')->firstOrFail();

        $this->assertTrue($superadmin->permissions->pluck('name')->contains('id_cards.generate'));
        $this->assertTrue($membershipOfficer->permissions->pluck('name')->contains('id_cards.generate'));
    }
}
