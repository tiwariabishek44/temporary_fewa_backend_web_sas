<?php

namespace Tests\Feature\Modules;

use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class NcdaBusinessDirectoryPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeds_ncda_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach ([
            'ncda_business_directory.view',
            'ncda_business_directory.moderate',
            'ncda_business_directory.fields.manage',
            'ncda_business_directory.settings.manage',
            'ncda_business_directory.categories.view',
            'ncda_business_directory.categories.manage',
        ] as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name]);
        }
    }
}
