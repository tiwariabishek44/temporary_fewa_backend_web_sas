<?php

namespace Tests\Feature\Membership;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Support\Membership\AdminPhotoCopySetting;
use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The guarded Rolpali-default writer for the admin-manual-add photo-copy
 * setting. Proves it seeds ON only for the Rolpali tenant and no-ops for
 * everyone else — which is what stops the seeding migration (which runs for
 * EVERY tenant) from enabling the copy fleet-wide. Mirrors
 * tests/Feature/Home/GuestCtaDefaultTest.php exactly.
 */
class AdminPhotoCopySettingTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AppSetting::query()->where('key', AdminPhotoCopySetting::SETTING_KEY)->delete();
        Settings::flushCache();
    }

    private function tenant(string $id, ?string $slug = null): Tenant
    {
        $tenant = new Tenant;
        $tenant->id = $id;
        $tenant->slug = $slug ?? $id;

        return $tenant;
    }

    public function test_is_rolpali_matches_id_or_slug_only(): void
    {
        $this->assertTrue(AdminPhotoCopySetting::isRolpali($this->tenant('rolpali-sewa')));
        // Match on slug even if the primary key differs.
        $this->assertTrue(AdminPhotoCopySetting::isRolpali($this->tenant('some-id', 'rolpali-sewa')));
        // Match on id even if the slug differs.
        $this->assertTrue(AdminPhotoCopySetting::isRolpali($this->tenant('rolpali-sewa', 'other')));

        $this->assertFalse(AdminPhotoCopySetting::isRolpali($this->tenant('ncda')));
        $this->assertFalse(AdminPhotoCopySetting::isRolpali($this->tenant('rolpali')));
        $this->assertFalse(AdminPhotoCopySetting::isRolpali(null));
    }

    public function test_is_enabled_defaults_false_globally(): void
    {
        $this->assertFalse(AdminPhotoCopySetting::isEnabled());
    }

    public function test_is_enabled_reflects_the_stored_setting(): void
    {
        AppSetting::updateValue(AdminPhotoCopySetting::SETTING_KEY, ['value_bool' => true]);
        Settings::flushCache();

        $this->assertTrue(AdminPhotoCopySetting::isEnabled());
    }

    public function test_seed_writes_on_for_rolpali(): void
    {
        $wrote = AdminPhotoCopySetting::seedForTenant($this->tenant('rolpali-sewa'));

        $this->assertTrue($wrote);
        $this->assertTrue(AdminPhotoCopySetting::isEnabled());
        $this->assertDatabaseHas('app_settings', [
            'key' => AdminPhotoCopySetting::SETTING_KEY,
            'value_bool' => 1,
        ]);
    }

    public function test_seed_is_idempotent_for_rolpali(): void
    {
        $this->assertTrue(AdminPhotoCopySetting::seedForTenant($this->tenant('rolpali-sewa')));
        // Second run must not clobber / duplicate.
        $this->assertFalse(AdminPhotoCopySetting::seedForTenant($this->tenant('rolpali-sewa')));

        $this->assertSame(
            1,
            AppSetting::query()->where('key', AdminPhotoCopySetting::SETTING_KEY)->count()
        );
    }

    public function test_seed_no_ops_for_non_rolpali_tenant(): void
    {
        $wrote = AdminPhotoCopySetting::seedForTenant($this->tenant('ncda'));

        $this->assertFalse($wrote);
        $this->assertFalse(AdminPhotoCopySetting::isEnabled());
        $this->assertDatabaseMissing('app_settings', [
            'key' => AdminPhotoCopySetting::SETTING_KEY,
        ]);
    }

    public function test_seed_no_ops_for_null_tenant(): void
    {
        $this->assertFalse(AdminPhotoCopySetting::seedForTenant(null));
        $this->assertDatabaseMissing('app_settings', [
            'key' => AdminPhotoCopySetting::SETTING_KEY,
        ]);
    }
}
