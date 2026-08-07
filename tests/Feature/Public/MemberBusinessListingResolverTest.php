<?php

namespace Tests\Feature\Public;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\ModuleSector;
use App\Models\NcdaBusinessListing;
use App\Models\Province;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\User;
use App\Support\Members\MemberBusinessListingResolver;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * The public member profile's business card, across BOTH directory modules.
 *
 * Why this suite exists: `public/members/show.blade.php` used to read
 * `$member->user?->businessListing` — the LEGACY `business_directory` table —
 * with no awareness of `ncda_business_directory`, the NCDA-only fork with its
 * own table, model and public route. NCDA is about to UNINSTALL the legacy
 * module (it runs the fork), which would have silently stripped the business
 * card and link from every NCDA member profile. MemberBusinessListingResolver
 * centralises the precedence so it is stated once and testable; this suite
 * pins it.
 *
 * The four behaviours, and why each is load-bearing:
 *
 *  1. Fork enabled  → resolve from `ncda_business_listings`, link to the FORK
 *     route. (The regression the change exists to prevent.)
 *  2. Legacy only   → byte-identical to the pre-change behaviour: legacy table,
 *     legacy route. (~12 tenants must not notice anything.)
 *  3. Owning module DISABLED → the business name still renders, as PLAIN TEXT
 *     with NO link. This was the PRE-EXISTING behaviour (the view always showed
 *     the card off the row and only gated the LINK), and it must be preserved —
 *     it is deliberately NOT a "hide the card" change.
 *  4. No user / no listing / non-active listing → nothing to show.
 *
 * Tenancy is bound with the bootstrappers emptied (the InitializesNcdaTenant
 * rationale): the module gate only reads tenant()->slug, and skipping the
 * DatabaseTenancyBootstrapper keeps the `mysql` connection inside
 * RefreshDatabase's per-test transaction, so factory rows don't leak between
 * tests.
 */
class MemberBusinessListingResolverTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);

        // No DB switch/reconnect — tenant() is bound for Settings only.
        config(['tenancy.bootstrappers' => []]);

        // Reference data the listing factories look up.
        $province = Province::create(['name_en' => 'Bagmati', 'is_active' => true]);
        $district = District::create(['province_id' => $province->id, 'name_en' => 'Kathmandu', 'is_active' => true]);
        LocalLevel::create(['district_id' => $district->id, 'name_en' => 'KMC', 'type' => 'metropolitan', 'is_active' => true]);

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    /**
     * Bind a tenant and install the given modules. `ncda_business_directory` is
     * `only_tenants: ['ncda']`, so the fork can only ever be enabled under the
     * `ncda` slug — the same hard-lock production relies on.
     *
     * @param  list<string>  $modules
     */
    private function bindTenantWithModules(string $slug, array $modules): Tenant
    {
        $tenant = $this->createTestTenant($slug);
        tenancy()->initialize($tenant);

        // Pin BOTH directory modules' mirror state explicitly — ON when requested,
        // OFF otherwise. `app_settings.modules.*` is the FIRST authority in
        // Settings::moduleInstalledState(), so setting it here makes the resolver's
        // isModuleEnabled() reads deterministic AND immune to any modules.* row a
        // sibling suite's MirrorModuleStateToTenant listener has committed to the
        // shared tenant DB (its $tenant->run() reconnect escapes RefreshDatabase's
        // transaction, so such rows leak across tests in one process).
        foreach ([MemberBusinessListingResolver::LEGACY_MODULE, MemberBusinessListingResolver::FORK_MODULE] as $module) {
            $on = in_array($module, $modules, true);

            AppSetting::updateValue("modules.{$module}", ['value_bool' => $on]);

            if (! $on) {
                continue;
            }

            TenantModule::create([
                'tenant_id' => $tenant->id,
                'module_key' => $module,
                'is_installed' => true,
            ]);

            // The legacy module is a specialty module → it is ALSO sector-gated,
            // so it needs a module_sector row to actually come out enabled. The
            // fork bypasses the sector gate via its `only_tenants` allowlist.
            if ($module === MemberBusinessListingResolver::LEGACY_MODULE) {
                ModuleSector::query()->updateOrCreate(
                    ['sector_id' => $tenant->sector_id, 'module_key' => $module],
                    ['override_default_install' => null, 'sort_order' => 0],
                );
            }
        }

        Settings::flushCache();

        return $tenant;
    }

    public function test_fork_enabled_resolves_the_ncda_listing_and_links_to_the_fork_route(): void
    {
        $this->bindTenantWithModules('ncda', [MemberBusinessListingResolver::FORK_MODULE]);
        $this->assertTrue(Settings::isModuleEnabled(MemberBusinessListingResolver::FORK_MODULE), 'guard: fork must be enabled');

        $user = User::factory()->create();
        $listing = NcdaBusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'NCDA Pharma House',
        ]);

        $resolved = MemberBusinessListingResolver::listingFor($user->fresh());

        $this->assertInstanceOf(NcdaBusinessListing::class, $resolved);
        $this->assertSame($listing->id, $resolved->id);
        $this->assertSame('NCDA Pharma House', $resolved->business_name);

        $this->assertTrue(MemberBusinessListingResolver::usesFork());
        $this->assertSame('ncdaBusinessListing', MemberBusinessListingResolver::relation());

        $this->assertSame(
            route('public.ncda-business-directory.show', $listing),
            MemberBusinessListingResolver::urlFor($resolved),
            'the fork listing must link to the FORK public route, not the legacy one',
        );
    }

    /**
     * The tenant NCDA is today: BOTH modules installed. The fork must win, so
     * exactly ONE card renders — not two, and not the legacy one.
     */
    public function test_fork_wins_over_a_legacy_row_when_both_modules_are_enabled(): void
    {
        $this->bindTenantWithModules('ncda', [
            MemberBusinessListingResolver::FORK_MODULE,
            MemberBusinessListingResolver::LEGACY_MODULE,
        ]);

        $this->assertTrue(Settings::isModuleEnabled(MemberBusinessListingResolver::FORK_MODULE));
        $this->assertTrue(
            Settings::isModuleEnabled(MemberBusinessListingResolver::LEGACY_MODULE),
            'guard: both modules must be live, or this does not reproduce NCDA pre-uninstall',
        );

        $user = User::factory()->create();
        BusinessListing::factory()->create(['user_id' => $user->id, 'business_name' => 'Legacy Row']);
        $fork = NcdaBusinessListing::factory()->create(['user_id' => $user->id, 'business_name' => 'Fork Row']);

        $resolved = MemberBusinessListingResolver::listingFor($user->fresh());

        $this->assertInstanceOf(NcdaBusinessListing::class, $resolved);
        $this->assertSame($fork->id, $resolved->id);
        $this->assertSame('Fork Row', $resolved->business_name);
        $this->assertSame(
            route('public.ncda-business-directory.show', $fork),
            MemberBusinessListingResolver::urlFor($resolved),
        );
    }

    /**
     * THE ~12-TENANT REGRESSION: with only the legacy module, behaviour must be
     * exactly what it was before the resolver existed.
     */
    public function test_legacy_module_only_resolves_the_legacy_listing_and_route(): void
    {
        $this->bindTenantWithModules('legacytenant', [MemberBusinessListingResolver::LEGACY_MODULE]);
        $this->assertTrue(Settings::isModuleEnabled(MemberBusinessListingResolver::LEGACY_MODULE), 'guard: legacy must be enabled');
        $this->assertFalse(MemberBusinessListingResolver::usesFork());

        $user = User::factory()->create();
        $listing = BusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Everest Store',
        ]);

        $resolved = MemberBusinessListingResolver::listingFor($user->fresh());

        $this->assertInstanceOf(BusinessListing::class, $resolved);
        $this->assertSame($listing->id, $resolved->id);
        $this->assertSame('businessListing', MemberBusinessListingResolver::relation());

        $this->assertSame(
            route('public.business-directory.show', $listing),
            MemberBusinessListingResolver::urlFor($resolved),
        );
    }

    /**
     * PRE-EXISTING BEHAVIOUR, PRESERVED. With the owning module OFF, the old
     * view still rendered the business name off a leftover row — as plain,
     * unlinked text. Only the LINK was ever module-gated. Returning the listing
     * (card renders) while returning a null URL (no link) is what keeps
     * show.blade.php byte-identical in this case.
     */
    public function test_listing_still_renders_but_is_unlinked_when_the_owning_module_is_disabled(): void
    {
        // Tenant with NEITHER directory module installed.
        $this->bindTenantWithModules('nodirectory', []);
        $this->assertFalse(Settings::isModuleEnabled(MemberBusinessListingResolver::LEGACY_MODULE), 'guard: legacy must be off');
        $this->assertFalse(Settings::isModuleEnabled(MemberBusinessListingResolver::FORK_MODULE), 'guard: fork must be off');

        $user = User::factory()->create();
        BusinessListing::factory()->create(['user_id' => $user->id, 'business_name' => 'Orphan Store']);

        $resolved = MemberBusinessListingResolver::listingFor($user->fresh());

        $this->assertInstanceOf(BusinessListing::class, $resolved, 'the card must still render — the module gate never hid the NAME');
        $this->assertSame('Orphan Store', $resolved->business_name);

        $this->assertNull(
            MemberBusinessListingResolver::urlFor($resolved),
            'with the owning module off there must be NO link — the name renders as plain text',
        );
    }

    public function test_null_user_resolves_to_nothing(): void
    {
        $this->bindTenantWithModules('legacytenant', [MemberBusinessListingResolver::LEGACY_MODULE]);

        $this->assertNull(MemberBusinessListingResolver::listingFor(null));
        $this->assertNull(MemberBusinessListingResolver::urlFor(null));
    }

    public function test_user_without_a_listing_resolves_to_nothing(): void
    {
        $this->bindTenantWithModules('legacytenant', [MemberBusinessListingResolver::LEGACY_MODULE]);

        $this->assertNull(MemberBusinessListingResolver::listingFor(User::factory()->create()));
    }

    /**
     * A non-ACTIVE listing (pending/rejected/unlisted) is not public, and never
     * was — the old view gated on `status === STATUS_ACTIVE`, which the resolver
     * reproduces via isActive().
     */
    public function test_inactive_listing_resolves_to_nothing(): void
    {
        $this->bindTenantWithModules('legacytenant', [MemberBusinessListingResolver::LEGACY_MODULE]);

        $user = User::factory()->create();
        BusinessListing::factory()->rejected()->create(['user_id' => $user->id]);

        $this->assertNull(MemberBusinessListingResolver::listingFor($user->fresh()));
    }

    /**
     * The eager-load in PublicMemberShowController is built from relation(), so
     * a fork tenant must never be told to load the legacy relation (that would
     * both N+1 and read the wrong table). Pinning the two relation names here
     * means the controller's `with()` cannot drift from what listingFor() reads.
     */
    public function test_relation_name_tracks_the_enabled_module(): void
    {
        $this->bindTenantWithModules('ncda', [MemberBusinessListingResolver::FORK_MODULE]);
        $this->assertSame('ncdaBusinessListing', MemberBusinessListingResolver::relation());

        $this->assertTrue(
            method_exists(User::class, 'ncdaBusinessListing'),
            'the relation the controller eager-loads must actually exist on User',
        );
        $this->assertTrue(method_exists(User::class, 'businessListing'));
    }
}
