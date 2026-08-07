<?php

namespace Tests\Feature\Availability;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\AvailabilityPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class AvailabilityPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_permissions_and_grants_superadmin(): void
    {
        Role::query()->firstOrCreate(['name' => 'superadmin'], ['display_name' => 'Superadmin']);

        (new AvailabilityPermissionsSeeder)->run();

        foreach (['availability.view', 'availability.manage', 'availability.moderate'] as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name, 'group' => 'availability']);
        }

        $superadmin = Role::query()->where('name', 'superadmin')->first();
        $granted = $superadmin->permissions()->whereIn('name', [
            'availability.view', 'availability.manage', 'availability.moderate',
        ])->count();
        $this->assertSame(3, $granted);
    }

    public function test_seeder_is_idempotent(): void
    {
        Role::query()->firstOrCreate(['name' => 'superadmin'], ['display_name' => 'Superadmin']);

        (new AvailabilityPermissionsSeeder)->run();
        (new AvailabilityPermissionsSeeder)->run();

        $this->assertSame(1, Permission::query()->where('name', 'availability.view')->count());
    }
}
