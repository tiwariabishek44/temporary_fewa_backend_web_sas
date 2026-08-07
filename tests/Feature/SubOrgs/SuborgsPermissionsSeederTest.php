<?php

namespace Tests\Feature\SubOrgs;

use App\Models\Permission;
use Database\Seeders\SubOrgsPermissionsSeeder;
use Tests\TestCase;

class SuborgsPermissionsSeederTest extends TestCase
{
    public function test_seeds_suborg_permissions_idempotently(): void
    {
        (new SubOrgsPermissionsSeeder)->run();
        (new SubOrgsPermissionsSeeder)->run(); // second run must not duplicate

        $this->assertSame(1, Permission::where('name', 'suborgs.view')->count());
        $this->assertSame(1, Permission::where('name', 'suborgs.manage')->count());
    }
}
