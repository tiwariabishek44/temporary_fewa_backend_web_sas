<?php

namespace Tests\Feature\Admin\Recall;

use App\Models\Permission;
use App\Support\Settings\Settings;
use Database\Seeders\RecallVisibilitySettingsSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

class PermissionsSeederTest extends TestCase
{
    use RefreshDatabase;
    public function test_seeds_four_recall_permissions(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        foreach ([
            'recall.notices.manage', 'recall.notices.view',
            'recall.reports.view',   'setting.visibility.edit',
        ] as $perm) {
            $this->assertNotNull(Permission::where('name', $perm)->first(), "Missing: $perm");
        }
    }

    public function test_seeds_default_audience_scope_to_registered(): void
    {
        $this->seed(RecallVisibilitySettingsSeeder::class);

        Settings::flushCache();

        $this->assertSame('registered', Settings::get('recall.audience_scope'));
        $this->assertSame('registered', Settings::get('business_directory.audience_scope'));
    }
}
