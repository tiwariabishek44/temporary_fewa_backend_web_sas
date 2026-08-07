<?php

namespace Tests\Feature\Providers;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Providers\SmsConfigOverrideProvider;
use App\Support\Settings\Settings;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Verifies SmsConfigOverrideProvider applies config('sms.fewatech.*') via the
 * real tenancy lifecycle events (TenancyBootstrapped /
 * RevertedToCentralContext), exactly as production does — NOT via a manual
 * boot-time call.
 *
 * These tests would FAIL against an implementation that overlaid config at
 * provider boot (a no-op because tenant() is null then) and that assigned
 * config only when filled() (which bleeds a prior tenant's token across a
 * long-lived queue worker).
 */
class SmsConfigOverrideProviderTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private const ENV_BASE_URL = 'https://env.example/sms';

    private const ENV_THRESHOLD = 100;

    protected function setUp(): void
    {
        parent::setUp();

        // Create the test tenants up-front (central context).
        $this->createTestTenant('sms-a');
        $this->createTestTenant('sms-b');

        // Establish KNOWN pristine defaults, then register a fresh provider so
        // its listeners capture THESE defaults (the globally-registered
        // provider captured whatever was in config at app-boot). Because
        // listeners fire in registration order, this last-registered listener
        // writes config last and therefore wins.
        config([
            'sms.fewatech.base_url' => self::ENV_BASE_URL,
            'sms.fewatech.token' => null,
            'sms.fewatech.low_balance_threshold' => self::ENV_THRESHOLD,
        ]);

        (new SmsConfigOverrideProvider($this->app))->boot();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    private function tenant(string $slug): Tenant
    {
        return Tenant::query()->findOrFail($slug);
    }

    private function clearTenantSmsState(Tenant $tenant): void
    {
        $tenant->run(function () {
            AppSetting::query()->whereIn('key', [
                'sms.fewatech.base_url',
                'sms.fewatech.low_balance_threshold',
            ])->delete();
            Settings::flushCache();
        });

        if ($tenant->hasSecret('sms.fewatech.token')) {
            $tenant->forgetSecret('sms.fewatech.token');
        }
    }

    public function test_central_context_keeps_pristine_defaults(): void
    {
        // No tenancy initialized: the boot-time listener registration must NOT
        // have applied anything; config still equals the env defaults.
        $this->assertFalse(tenancy()->initialized);
        $this->assertSame(self::ENV_BASE_URL, config('sms.fewatech.base_url'));
        $this->assertNull(config('sms.fewatech.token'));
    }

    public function test_tenancy_bootstrapped_event_applies_tenant_config(): void
    {
        $tenant = $this->tenant('sms-a');
        $this->clearTenantSmsState($tenant);

        $tenant->run(function () {
            AppSetting::updateValue('sms.fewatech.base_url', ['value_string' => 'https://fewatech.com.np/teams/api/sms/']);
            AppSetting::updateValue('sms.fewatech.low_balance_threshold', ['value_int' => 250]);
            Settings::flushCache();
        });
        $tenant->setSecret('sms.fewatech.token', 'tsk_live_secret');

        // Initializing tenancy fires TenancyBootstrapped — the overlay must be
        // applied by the event, NOT by any manual call here.
        tenancy()->initialize($tenant);

        $this->assertSame('https://fewatech.com.np/teams/api/sms', config('sms.fewatech.base_url')); // trailing slash trimmed
        $this->assertSame(250, config('sms.fewatech.low_balance_threshold'));
        $this->assertSame('tsk_live_secret', config('sms.fewatech.token'));

        // Reverting to central restores the pristine defaults.
        tenancy()->end();

        $this->assertSame(self::ENV_BASE_URL, config('sms.fewatech.base_url'));
        $this->assertSame(self::ENV_THRESHOLD, config('sms.fewatech.low_balance_threshold'));
        $this->assertNull(config('sms.fewatech.token'));
    }

    public function test_token_does_not_bleed_across_tenants_in_long_lived_process(): void
    {
        // Simulates queue:work: two tenants processed back-to-back in one
        // process that keeps config() between jobs. Tenant A HAS a token,
        // tenant B does NOT. B must NOT inherit A's token.
        $tenantA = $this->tenant('sms-a');
        $tenantB = $this->tenant('sms-b');

        $this->clearTenantSmsState($tenantA);
        $this->clearTenantSmsState($tenantB);

        $tenantA->setSecret('sms.fewatech.token', 'AAA');
        // tenantB intentionally has no sms.fewatech.token secret.

        // --- Job for tenant A ---
        tenancy()->initialize($tenantA);
        $this->assertSame('AAA', config('sms.fewatech.token'));
        tenancy()->end();

        // Back in central context the default is restored.
        $this->assertNull(config('sms.fewatech.token'));

        // --- Job for tenant B (no token) in the SAME process ---
        tenancy()->initialize($tenantB);
        $this->assertNull(
            config('sms.fewatech.token'),
            'Token-less tenant B must reset to the default, not inherit tenant A\'s token.'
        );
        tenancy()->end();
    }
}
