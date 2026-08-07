<?php

namespace App\Providers;

use App\Events\Alerts\AlertPublished;
use App\Models\BusinessListing;
use App\Models\ChatMessage;
use App\Models\DocumentType;
use App\Models\NcdaBusinessListing;
use App\Models\ProductListing;
use App\Models\SubOrg;
use App\Models\Tenant;
use App\Observers\ChatMessageObserver;
use App\Observers\DocumentTypeCacheObserver;
use App\Observers\SubOrgObserver;
use App\Observers\TenantProvisioningObserver;
use App\Policies\BusinessListingPolicy;
use App\Policies\NcdaBusinessListingPolicy;
use App\Policies\ProductListingPolicy;
use App\Services\Alerts\AlertDispatcher;
use App\Services\Domains\DnsResolver;
use App\Services\Domains\PhpDnsResolver;
use App\Support\Industry\Industry;
use App\Support\Permissions\PermissionHelper;
use App\Support\Theme\Theme;
use CommerceGuys\Addressing\AddressFormat\AddressFormatRepository;
use CommerceGuys\Addressing\AddressFormat\AddressFormatRepositoryInterface;
use CommerceGuys\Addressing\Country\CountryRepository;
use CommerceGuys\Addressing\Country\CountryRepositoryInterface;
use CommerceGuys\Addressing\Subdivision\SubdivisionRepository;
use CommerceGuys\Addressing\Subdivision\SubdivisionRepositoryInterface;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Custom-domain ownership verification resolves DNS through this
        // abstraction; production uses real lookups, tests swap in a fake.
        $this->app->bind(
            DnsResolver::class,
            PhpDnsResolver::class,
        );

        // libaddressinput (commerceguys/addressing) — the metadata source behind
        // the country-driven address schema for every country except Nepal.
        // Singletons: each repository lazy-loads and then memoises its JSON
        // definitions, so sharing one instance keeps the country list and the
        // subdivision files off the disk after their first read.
        $this->app->singleton(
            AddressFormatRepositoryInterface::class,
            AddressFormatRepository::class,
        );

        $this->app->singleton(
            SubdivisionRepositoryInterface::class,
            SubdivisionRepository::class,
        );

        $this->app->singleton(
            CountryRepositoryInterface::class,
            CountryRepository::class,
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Blade::if('admincan', fn (string $ability) => PermissionHelper::adminCan(auth('admin')->user(), $ability));

        Blade::if('industry', fn (string ...$industries) => Industry::is(...$industries));

        View::composer('layouts.dashboard', function ($view): void {
            $view->with('theme', Theme::all());
        });

        // Notification listeners in app/Listeners are auto-registered by
        // Laravel's listener discovery. Do NOT register them explicitly here
        // as well — double registration fires every notification twice.

        // The alerts fan-out listener lives under app/Services/Alerts (not
        // app/Listeners), so listener auto-discovery never picks it up — wire it
        // explicitly. AlertDispatcher implements ShouldQueue, so the FCM
        // topic send is queued off the request that published the alert.
        Event::listen(AlertPublished::class, AlertDispatcher::class);

        Tenant::observe(TenantProvisioningObserver::class);
        DocumentType::observe(DocumentTypeCacheObserver::class);
        ChatMessage::observe(ChatMessageObserver::class);
        SubOrg::observe(SubOrgObserver::class);

        // Member-side policies for the business directory. Admin actions
        // (unlist/relist/approve/reject) are guarded by permission middleware
        // on the admin routes; this policy only gates owner-driven actions.
        Gate::policy(BusinessListing::class, BusinessListingPolicy::class);
        Gate::policy(NcdaBusinessListing::class, NcdaBusinessListingPolicy::class);
        Gate::policy(ProductListing::class, ProductListingPolicy::class);
    }
}
