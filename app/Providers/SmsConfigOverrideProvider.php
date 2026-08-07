<?php

namespace App\Providers;

use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Stancl\Tenancy\Events\RevertedToCentralContext;
use Stancl\Tenancy\Events\TenancyBootstrapped;
use Throwable;

/**
 * Applies admin-configurable Fewatech Teams SMS settings on top of the env
 * defaults, per tenant.
 *
 * Service providers boot during kernel bootstrap, BEFORE the tenancy
 * middleware runs (tenancy init is made highest-priority in
 * {@see TenancyServiceProvider::makeTenancyMiddlewareHighestPriority()}), so
 * `tenant()` is null at provider boot and a boot-time overlay would be a no-op
 * in production. Instead we hook the same events {@see TenancyServiceProvider}
 * uses for its app.url/cache overrides:
 *
 *   - {@see TenancyBootstrapped} fires on EVERY tenancy init — per web request
 *     AND per queued job (via QueueTenancyBootstrapper) — so the overlay is
 *     applied right after the active tenant is known.
 *   - {@see RevertedToCentralContext} fires when tenancy ends, restoring the
 *     pristine env/config defaults.
 *
 * Cross-tenant safety: `queue:work` is a long-lived process that keeps
 * `config()` between jobs. The listener ALWAYS assigns each key to
 * `tenantValue ?? $default` (never conditionally on filled()). A token-less
 * tenant therefore resets config back to the env default rather than
 * inheriting the previously-processed tenant's token — preventing a
 * cross-tenant credential leak.
 *
 * The per-tenant token lives in the encrypted tenant secret store
 * (`sms.fewatech.token`); the non-secret base URL + low-balance threshold live
 * in per-tenant AppSetting rows (`sms.fewatech.*`).
 */
class SmsConfigOverrideProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Captured in central context at boot, so these are the pristine
        // env/cached-config defaults (no tenant overlay has run yet).
        $defaults = [
            'base_url' => config('sms.fewatech.base_url'),
            'token' => config('sms.fewatech.token'),
            'low_balance_threshold' => config('sms.fewatech.low_balance_threshold'),
        ];

        Event::listen(TenancyBootstrapped::class, function () use ($defaults): void {
            try {
                $this->applyTenantOverrides($defaults);
            } catch (Throwable) {
                // Never let a settings/secret issue break tenancy bootstrap.
                // Fall back to the pristine defaults so SMS still works.
                $this->restoreDefaults($defaults);
            }
        });

        Event::listen(RevertedToCentralContext::class, function () use ($defaults): void {
            try {
                $this->restoreDefaults($defaults);
            } catch (Throwable) {
                // Best-effort restore; ignore.
            }
        });
    }

    /**
     * Apply the active tenant's SMS config, always assigning every key with a
     * default fallback so a token-less tenant cannot inherit a prior tenant's
     * value from the long-lived queue worker's config.
     *
     * @param  array{base_url: mixed, token: mixed, low_balance_threshold: mixed}  $defaults
     */
    private function applyTenantOverrides(array $defaults): void
    {
        $baseUrl = Settings::get('sms.fewatech.base_url', $defaults['base_url']);
        $lowBalanceThreshold = Settings::get('sms.fewatech.low_balance_threshold', $defaults['low_balance_threshold']);

        $tenant = function_exists('tenant') ? tenant() : null;
        $token = ($tenant !== null && method_exists($tenant, 'getSecret'))
            ? $tenant->getSecret('sms.fewatech.token')
            : null;

        config([
            'sms.fewatech.base_url' => filled($baseUrl) ? rtrim((string) $baseUrl, '/') : $defaults['base_url'],
            'sms.fewatech.token' => filled($token) ? $token : $defaults['token'],
            'sms.fewatech.low_balance_threshold' => filled($lowBalanceThreshold) ? (int) $lowBalanceThreshold : $defaults['low_balance_threshold'],
        ]);
    }

    /**
     * @param  array{base_url: mixed, token: mixed, low_balance_threshold: mixed}  $defaults
     */
    private function restoreDefaults(array $defaults): void
    {
        config([
            'sms.fewatech.base_url' => $defaults['base_url'],
            'sms.fewatech.token' => $defaults['token'],
            'sms.fewatech.low_balance_threshold' => $defaults['low_balance_threshold'],
        ]);
    }
}
