<?php

namespace Tests\Feature\Home;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Support\Home\GuestCtaDefault;
use App\Support\Settings\Settings;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The guarded Rolpali-default writer. Proves it seeds ON only for the Rolpali
 * tenant and no-ops for everyone else — which is what stops the seeding
 * migration (which runs for EVERY tenant) from enabling the CTA fleet-wide.
 *
 * Tenants here are unsaved in-memory models: seedForTenant() gates purely on
 * their id/slug, and the AppSetting write it performs lands in the current
 * (test) tenant DB, so no central tenants row is needed to exercise the guard.
 */
class GuestCtaDefaultTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AppSetting::query()->where('key', GuestCtaDefault::SETTING_KEY)->delete();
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
        $this->assertTrue(GuestCtaDefault::isRolpali($this->tenant('rolpali-sewa')));
        // Match on slug even if the primary key differs.
        $this->assertTrue(GuestCtaDefault::isRolpali($this->tenant('some-id', 'rolpali-sewa')));
        // Match on id even if the slug differs.
        $this->assertTrue(GuestCtaDefault::isRolpali($this->tenant('rolpali-sewa', 'other')));

        $this->assertFalse(GuestCtaDefault::isRolpali($this->tenant('ncda')));
        $this->assertFalse(GuestCtaDefault::isRolpali($this->tenant('rolpali')));
        $this->assertFalse(GuestCtaDefault::isRolpali(null));
    }

    public function test_seed_writes_on_for_rolpali(): void
    {
        $wrote = GuestCtaDefault::seedForTenant($this->tenant('rolpali-sewa'));

        $this->assertTrue($wrote);
        $this->assertTrue((bool) Settings::get(GuestCtaDefault::SETTING_KEY, false));
        $this->assertDatabaseHas('app_settings', [
            'key' => GuestCtaDefault::SETTING_KEY,
            'value_bool' => 1,
        ]);
    }

    public function test_seed_is_idempotent_for_rolpali(): void
    {
        $this->assertTrue(GuestCtaDefault::seedForTenant($this->tenant('rolpali-sewa')));
        // Second run must not clobber / duplicate.
        $this->assertFalse(GuestCtaDefault::seedForTenant($this->tenant('rolpali-sewa')));

        $this->assertSame(
            1,
            AppSetting::query()->where('key', GuestCtaDefault::SETTING_KEY)->count()
        );
    }

    public function test_seed_no_ops_for_non_rolpali_tenant(): void
    {
        $wrote = GuestCtaDefault::seedForTenant($this->tenant('ncda'));

        $this->assertFalse($wrote);
        $this->assertFalse((bool) Settings::get(GuestCtaDefault::SETTING_KEY, false));
        $this->assertDatabaseMissing('app_settings', [
            'key' => GuestCtaDefault::SETTING_KEY,
        ]);
    }

    public function test_seed_no_ops_for_null_tenant(): void
    {
        $this->assertFalse(GuestCtaDefault::seedForTenant(null));
        $this->assertDatabaseMissing('app_settings', [
            'key' => GuestCtaDefault::SETTING_KEY,
        ]);
    }
}
