<?php

namespace Tests\Unit\Support\Settings;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * AppSetting::updateValue() self-flushes the tenant-scoped settings cache.
 *
 * Settings::all() memoises every setting for ~300s (config settings.cache_ttl).
 * Before this fix, a writer that forgot Settings::flushCache() left public pages
 * serving the STALE cached value for the whole TTL. updateValue() now invalidates
 * the cache after every persist, so a write is visible immediately — the systemic
 * guard behind the per-call flush sites.
 *
 * @group merge-gate
 */
class AppSettingFlushesCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_write_is_visible_immediately_because_the_cache_is_flushed(): void
    {
        AppSetting::updateValue('membership.grace_period_days', ['value_int' => 5]);

        // Prime the settings cache with the current value.
        $this->assertSame(5, Settings::getInt('membership.grace_period_days'));

        // A second write must invalidate the cache, so the NEW value is served
        // immediately instead of the cached 5 for the rest of the TTL.
        AppSetting::updateValue('membership.grace_period_days', ['value_int' => 99]);

        $this->assertSame(99, Settings::getInt('membership.grace_period_days'));
    }

    public function test_a_newly_written_key_appears_in_the_recomputed_snapshot(): void
    {
        // Prime a snapshot that does NOT contain the key below.
        Settings::all();

        // Write it + self-flush. The next read MUST miss the cache and recompute;
        // a stale (pre-write) snapshot would lack the key and fall back to null.
        AppSetting::updateValue('audit.perf.flush_probe', ['value_bool' => true]);

        $this->assertTrue((bool) Settings::get('audit.perf.flush_probe'));
    }
}
