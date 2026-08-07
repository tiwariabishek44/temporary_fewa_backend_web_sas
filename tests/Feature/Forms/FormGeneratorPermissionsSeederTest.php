<?php

namespace Tests\Feature\Forms;

use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\FormGeneratorPermissionsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Artisan;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class FormGeneratorPermissionsSeederTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'form_generator.view',
        'form_generator.create',
        'form_generator.update',
        'form_generator.delete',
        'form_generator.publish',
        'form_generator.submissions.view',
        'form_generator.submissions.export',
    ];

    public function test_seeder_creates_the_seven_permissions_and_grants_them_to_superadmin(): void
    {
        // The superadmin role must exist for the seeder to grant against it.
        Artisan::call('db:seed', ['--class' => RolesAndPermissionsSeeder::class]);

        Artisan::call('db:seed', ['--class' => FormGeneratorPermissionsSeeder::class]);

        foreach (self::PERMISSIONS as $name) {
            $this->assertTrue(
                Permission::query()->where('name', $name)->exists(),
                "Expected permission {$name} to be seeded."
            );
        }

        $this->assertSame(
            'form_generator',
            Permission::query()->where('name', 'form_generator.view')->value('group')
        );

        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();
        foreach (self::PERMISSIONS as $name) {
            $this->assertTrue(
                $superadmin->permissions()->where('name', $name)->exists(),
                "Expected superadmin to have {$name}."
            );
        }
    }

    public function test_seeder_is_idempotent_no_duplicate_permissions_on_re_run(): void
    {
        Artisan::call('db:seed', ['--class' => RolesAndPermissionsSeeder::class]);

        Artisan::call('db:seed', ['--class' => FormGeneratorPermissionsSeeder::class]);
        Artisan::call('db:seed', ['--class' => FormGeneratorPermissionsSeeder::class]);

        foreach (self::PERMISSIONS as $name) {
            $this->assertSame(
                1,
                Permission::query()->where('name', $name)->count(),
                "Expected exactly one row for {$name} after re-running the seeder."
            );
        }

        $superadmin = Role::query()->where('name', 'superadmin')->firstOrFail();
        $this->assertSame(
            count(self::PERMISSIONS),
            $superadmin->permissions()->whereIn('name', self::PERMISSIONS)->count(),
            'Superadmin should hold each form_generator permission exactly once.'
        );
    }
}
