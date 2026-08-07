<?php

namespace Tests\Feature\I18n;

use App\Models\Tenant;
use App\Models\TenantTranslation;
use App\Models\Translation;
use App\Support\I18n\TranslationOverlay;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * The DB-backed terminology overlay (Layer A) and its single most important
 * property: the `dynamic_i18n` flag flips behaviour between "pure files" (OFF)
 * and "DB overlays files with the full fallback chain" (ON).
 *
 * Fallback chain exercised: tenant(locale) → master(locale) → master/file at
 * the default locale → key string.
 */
class TranslationOverlayTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Cache::flush();

        // A tenant context so tenant-override rows (tenant DB) are read. The
        // test tenant's db_name is pinned to the mysql test DB by CreatesTenant.
        $this->tenant = $this->createTestTenant('i18n');
        tenancy()->initialize($this->tenant);

        // Tenant-DB rows are NOT wrapped by the refresh-database transaction
        // (the tenant connection is swapped in), so clear them for isolation.
        // Central rows (Translation) ARE transaction-wrapped; wipe anyway.
        TenantTranslation::query()->delete();
        Translation::query()->delete();

        // Flag OFF by default; individual tests opt in via config.
        config(['i18n.enabled' => false]);
        Settings::flushCache();
        TranslationOverlay::flush();
    }

    protected function tearDown(): void
    {
        TenantTranslation::query()->delete();

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    /** Force a fresh translator so a prior load()'s in-memory cache never masks new rows. */
    private function freshTranslator(): void
    {
        $this->app->forgetInstance('translator');
    }

    public function test_flag_off_returns_file_value_and_reads_no_translation_rows(): void
    {
        // A master row that WOULD override common.save if the flag were on.
        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'OVERRIDDEN',
        ]);

        config(['i18n.enabled' => false]);
        Settings::flushCache();

        $touchedTranslations = false;
        DB::listen(function ($query) use (&$touchedTranslations): void {
            if (str_contains($query->sql, 'translations')) {
                $touchedTranslations = true;
            }
        });

        $this->freshTranslator();
        $value = __('common.save');

        $this->assertSame('Save', $value, 'Flag OFF must return the untouched file value.');
        $this->assertFalse($touchedTranslations, 'Flag OFF must not read the translations table.');
    }

    public function test_flag_on_master_row_overrides_file(): void
    {
        config(['i18n.enabled' => true]);
        Settings::flushCache();

        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Master Save',
        ]);
        TranslationOverlay::flush();

        $this->freshTranslator();
        $this->assertSame('Master Save', __('common.save'));
    }

    public function test_flag_on_tenant_row_overrides_master(): void
    {
        config(['i18n.enabled' => true]);
        Settings::flushCache();

        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Master Save',
        ]);
        TenantTranslation::create([
            'scope' => Translation::SCOPE_TENANT,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Tenant Save',
        ]);
        TranslationOverlay::flush();

        $this->freshTranslator();
        $this->assertSame('Tenant Save', __('common.save'));
    }

    public function test_flag_on_missing_locale_falls_back_to_default(): void
    {
        config(['i18n.enabled' => true]);
        Settings::flushCache();

        // Key exists only for the default locale (en) and only in the DB.
        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'dynamic_only', 'value' => 'EN Only',
        ]);
        TranslationOverlay::flush();

        $this->freshTranslator();
        // Requested in 'ne' (no ne row, not in any file) → falls back to en.
        $this->assertSame('EN Only', trans('common.dynamic_only', [], 'ne'));
    }

    public function test_flag_on_missing_key_falls_back_to_file_then_key_string(): void
    {
        config(['i18n.enabled' => true]);
        Settings::flushCache();
        TranslationOverlay::flush();

        $this->freshTranslator();
        // No DB row for common.save → falls through to the bundled file value.
        $this->assertSame('Save', __('common.save'));
        // No DB row and no file entry → Laravel returns the key string itself.
        $this->assertSame('common.totally_absent_key', __('common.totally_absent_key'));
    }

    public function test_version_counter_is_shared_across_scopes(): void
    {
        // The version counter must live in a store pinned to the central
        // connection, NOT the tenant-swapped default store — otherwise a master
        // edit bumped in central context never invalidates tenant overlays.
        $this->assertSame(
            'central',
            config('cache.stores.'.config('i18n.cache_store').'.connection'),
            'Overlay cache store must be pinned to the central connection.',
        );

        // Bump the version from CENTRAL context (as a superadmin master edit would).
        tenancy()->end();
        $this->assertFalse(tenancy()->initialized);
        $bumped = TranslationOverlay::bumpVersion();

        // A TENANT-context read must observe the same bumped value (shared store),
        // so tenant overlays recompile rather than serving stale cache.
        tenancy()->initialize($this->tenant);
        $this->assertTrue(tenancy()->initialized);
        $this->assertSame($bumped, TranslationOverlay::version());
    }
}
