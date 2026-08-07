<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Stancl\JobPipeline\JobPipeline;
use Stancl\Tenancy\Events;
use Stancl\Tenancy\Jobs;
use Stancl\Tenancy\Listeners;
use Stancl\Tenancy\Middleware;

class TenancyServiceProvider extends ServiceProvider
{
    // By default, no namespace is used to support the callable array syntax.
    public static string $controllerNamespace = '';

    public function events()
    {
        return [
            // Tenant events
            Events\CreatingTenant::class => [],
            // ProvisionTenantJob owns the full lifecycle: it creates the DB,
            // runs migrations, seeds, creates the admin user, attaches the
            // trial plan, and sends the welcome mail — every step recorded in
            // tenant_provisioning_logs and visible on the status page. We must
            // NOT register stancl's CreateDatabase/MigrateDatabase/SeedDatabase
            // pipeline here — when queued, it races ProvisionTenantJob and
            // both try to migrate the same fresh DB ("Table users already
            // exists"). When sync it just makes Tenant::create() block for
            // 10-30s. ProvisionTenantJob.stepCreateDb is the single source of
            // truth.
            Events\TenantCreated::class => [],
            Events\SavingTenant::class => [],
            Events\TenantSaved::class => [],
            Events\UpdatingTenant::class => [],
            Events\TenantUpdated::class => [],
            Events\DeletingTenant::class => [],
            Events\TenantDeleted::class => [
                JobPipeline::make([
                    Jobs\DeleteDatabase::class,
                ])->send(function (Events\TenantDeleted $event) {
                    return $event->tenant;
                })->shouldBeQueued(false), // `false` by default, but you probably want to make this `true` for production.
            ],

            // Domain events
            Events\CreatingDomain::class => [],
            Events\DomainCreated::class => [],
            Events\SavingDomain::class => [],
            Events\DomainSaved::class => [],
            Events\UpdatingDomain::class => [],
            Events\DomainUpdated::class => [],
            Events\DeletingDomain::class => [],
            Events\DomainDeleted::class => [],

            // Database events
            Events\DatabaseCreated::class => [],
            Events\DatabaseMigrated::class => [],
            Events\DatabaseSeeded::class => [],
            Events\DatabaseRolledBack::class => [],
            Events\DatabaseDeleted::class => [],

            // Tenancy events
            Events\InitializingTenancy::class => [],
            Events\TenancyInitialized::class => [
                Listeners\BootstrapTenancy::class,
            ],

            Events\EndingTenancy::class => [],
            Events\TenancyEnded::class => [
                Listeners\RevertToCentralContext::class,
            ],

            Events\BootstrappingTenancy::class => [],
            Events\TenancyBootstrapped::class => [
                // Set APP_URL and Storage URLs to the tenant's domain.
                // Public disk URL points to stancl's tenant asset route, which serves
                // files from the active tenant's suffixed disk root.
                // Also switch the database cache store to the default (tenant) connection
                // so cache keys are isolated per tenant.
                function (Events\TenancyBootstrapped $event) {
                    $domain = $event->tenancy->tenant->domains()->where('is_primary', true)->first();
                    if ($domain) {
                        $request = request();
                        $scheme = $request->getScheme();
                        $baseDomain = config('app.domain', 'oms.saas');
                        $port = $request->getPort();

                        // CanonicalHost knows when the primary domain is a
                        // verified+ssl-active CUSTOM hostname (used verbatim)
                        // vs a bare subdomain label (suffixed with the platform
                        // base domain). This makes app.url, forceRootUrl and the
                        // tenant asset disk URL resolve on the canonical host so
                        // links, og:url and uploaded-asset URLs all match.
                        $url = \App\Support\Domains\CanonicalHost::baseUrlFor(
                            $domain,
                            $scheme,
                            $baseDomain,
                            $port,
                        );
                        config(['app.url' => $url]);
                        config(['filesystems.disks.public.url' => $url . '/tenancy/assets']);
                        url()->forceRootUrl($url);
                        app('filesystem')->purge('public');
                    }

                    // Cache is in central DB by default; switch to tenant connection
                    // (null = use default db connection, which stancl points at the
                    // active tenant) and purge the cached store instance.
                    config(['cache.stores.database.connection' => null]);
                    app('cache')->forgetDriver('database');
                },
            ],
            Events\RevertingToCentralContext::class => [],
            Events\RevertedToCentralContext::class => [
                // Restore APP_URL, Storage URLs and cache connection to central context.
                function () {
                    $url = env('APP_URL', 'http://oms.saas');
                    config(['app.url' => $url]);
                    config(['filesystems.disks.public.url' => $url . '/storage']);
                    url()->forceRootUrl($url);
                    app('filesystem')->purge('public');

                    config(['cache.stores.database.connection' => env('DB_CACHE_CONNECTION', 'central')]);
                    app('cache')->forgetDriver('database');
                },
            ],

            // Resource syncing
            Events\SyncedResourceSaved::class => [
                Listeners\UpdateSyncedResource::class,
            ],

            // Fired only when a synced resource is changed in a different DB than the origin DB (to avoid infinite loops)
            Events\SyncedResourceChangedInForeignDatabase::class => [],
        ];
    }

    public function register()
    {
        //
    }

    public function boot()
    {
        $this->bootEvents();
        $this->mapRoutes();

        $this->makeTenancyMiddlewareHighestPriority();

        // Stancl's TenantAssetsController defaults to InitializeTenancyByDomain,
        // which fails here because tenants are identified by subdomain (`org1`)
        // not full domain (`org1.oms.saas`). Swap it for the nested-host-aware
        // wrapper (Sub-Orgs SP1 Phase D, task D2 -- security-review follow-up)
        // so /tenancy/assets/<path> resolves the active tenant correctly for
        // EVERY host shape, including a nested sub-org host. This is a THIRD
        // tenant-identification call site alongside the web (Initialize
        // TenancyForWebRequests) and API (routes/tenant.php) groups swapped in
        // tasks D2/D3 -- leaving it on the raw OrSubdomain leftmost-label
        // matcher would misresolve a nested host like uae.acme.oms.saas on
        // this route to a top-level tenant "uae" instead of the parent tenant.
        \Stancl\Tenancy\Controllers\TenantAssetsController::$tenancyMiddleware
            = \App\Http\Middleware\InitializeTenancyByNestedHost::class;
    }

    protected function bootEvents()
    {
        foreach ($this->events() as $event => $listeners) {
            foreach ($listeners as $listener) {
                if ($listener instanceof JobPipeline) {
                    $listener = $listener->toListener();
                }

                Event::listen($event, $listener);
            }
        }
    }

    protected function mapRoutes()
    {
        $this->app->booted(function () {
            if (file_exists(base_path('routes/tenant.php'))) {
                Route::namespace(static::$controllerNamespace)
                    ->group(base_path('routes/tenant.php'));
            }
        });
    }

    protected function makeTenancyMiddlewareHighestPriority()
    {
        $tenancyMiddleware = [
            // Even higher priority than the initialization middleware
            Middleware\PreventAccessFromCentralDomains::class,

            Middleware\InitializeTenancyByDomain::class,
            Middleware\InitializeTenancyBySubdomain::class,
            Middleware\InitializeTenancyByDomainOrSubdomain::class,
            // Sub-Orgs SP1 Phase D (task D2): same priority slot as the
            // OrSubdomain class above -- this is the additive wrapper that
            // replaced it at both web call sites (InitializeTenancyForWebRequests
            // + routes/tenant.php); it delegates to InitializeTenancyByDomain /
            // InitializeTenancyByDomainOrSubdomain internally, so both must stay
            // registered too.
            \App\Http\Middleware\InitializeTenancyByNestedHost::class,
            Middleware\InitializeTenancyByPath::class,
            Middleware\InitializeTenancyByRequestData::class,
        ];

        foreach (array_reverse($tenancyMiddleware) as $middleware) {
            $this->app[\Illuminate\Contracts\Http\Kernel::class]->prependToMiddlewarePriority($middleware);
        }
    }
}
