<?php

namespace Tests\Feature\Public;

use App\Models\AppSetting;
use App\Models\BusinessListing;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\ModuleSector;
use App\Models\Province;
use App\Models\Sector;
use App\Models\Tenant;
use App\Models\TenantModule;
use App\Models\User;
use App\Support\Members\MemberBusinessListingResolver;
use App\Support\Settings\Settings;
use Database\Seeders\SectorSeeder;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Public member profile "view business" link must be SECTOR-aware.
 *
 * The link once rendered on `$hasBusiness && Route::has(...)`, which is
 * tenant-blind (the business-directory route is registered for every tenant), so
 * a member with an active listing showed the link even in a tenant whose sector
 * excludes the directory. The fix additionally required
 * Settings::isModuleEnabled('business_directory').
 *
 * WHAT CHANGED (NCDA duplicate-directory removal): that gate is no longer
 * INLINE in the Blade. The view now delegates to MemberBusinessListingResolver,
 * which owns the precedence across BOTH directory modules (the NCDA fork wins
 * when enabled, else the legacy module) AND the module gate on the link. The
 * previous version of this test regex-extracted the inline
 * `@if ($hasBusiness && ...isModuleEnabled(...) && Route::has(...))` condition
 * from show.blade.php; that condition no longer exists, so the extraction is
 * re-pointed at the new shape.
 *
 * The GUARANTEE is unchanged and still file-derived, not hand-copied:
 *   - the view is asserted to DELEGATE (it must call the resolver and must not
 *     re-inline a raw `Route::has()`-only gate), and
 *   - the actions-slot `@if` is still extracted VERBATIM from the real file and
 *     rendered with `$businessUrl` produced by the REAL resolver under live
 *     tenant/sector context.
 * Dropping the module check (in the view or in the resolver) flips this red.
 */
class MemberShowBusinessLinkSectorGateTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Sector $sector;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class]);

        if (! Sector::where('key', 'cooperative')->exists()) {
            (new SectorSeeder)->run();
        }

        $this->sector = Sector::where('key', 'cooperative')->firstOrFail();
        $this->tenant = Tenant::create([
            'id' => 'membershow-gate',
            'name' => 'Member Show Gate',
            'slug' => 'membershow-gate',
            'admin_email' => 'a@b.com',
            'admin_name' => 'A',
            'sector_id' => $this->sector->id,
            'status' => 'active',
        ]);
        $this->tenant->setInternal('db_name', config('database.connections.mysql.database'));
        $this->tenant->save();

        // No bootstrappers => no DB switch/reconnect, so the listing rows created
        // below stay inside RefreshDatabase's per-test transaction. The gate only
        // reads tenant()->sector, which is all this binding needs to provide.
        config(['tenancy.bootstrappers' => []]);
        tenancy()->initialize($this->tenant);

        AppSetting::query()->whereIn('key', ['modules.business_directory'])->delete();
        TenantModule::query()->where('tenant_id', $this->tenant->id)
            ->whereIn('module_key', ['business_directory'])->delete();
        ModuleSector::query()->where('sector_id', $this->sector->id)
            ->where('module_key', 'business_directory')->delete();

        // Reference data the BusinessListing factory looks up.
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

    private function installBusinessDirectory(): void
    {
        TenantModule::query()->updateOrCreate(
            ['tenant_id' => $this->tenant->id, 'module_key' => 'business_directory'],
            ['is_installed' => true, 'installed_at' => now()],
        );
        Settings::flushCache();
    }

    private function addToSector(): void
    {
        ModuleSector::create([
            'sector_id' => $this->sector->id,
            'module_key' => 'business_directory',
            'override_default_install' => null,
            'sort_order' => 0,
        ]);
    }

    /**
     * Extract the business-link `@if` VERBATIM from the real member-show view and
     * render it with `$businessUrl` computed by the REAL resolver for a member
     * WITH an active listing. The only variable left is the sector gate.
     *
     * Pulling the condition from the file (rather than hand-copying a predicate)
     * means a regression in show.blade.php — re-inlining a `Route::has()`-only
     * gate, or linking off something other than the resolver — flips this test.
     */
    private function renderGate(): string
    {
        $view = file_get_contents(resource_path('views/public/members/show.blade.php'));

        // The view must DELEGATE the gate, not re-inline it.
        $this->assertStringContainsString(
            'MemberBusinessListingResolver::urlFor(',
            $view,
            'guard: the view must resolve the business URL through MemberBusinessListingResolver',
        );
        $this->assertStringNotContainsString(
            "Route::has('public.business-directory.show')",
            $view,
            'guard: the view must not re-inline the raw route/module gate — the resolver owns it',
        );

        // The actions-slot business link: `@if ($businessUrl)`
        $matched = preg_match('/@if \((\$businessUrl)\)/', $view, $m);
        $this->assertSame(1, $matched, 'could not locate the business-link @if in show.blade.php');

        $condition = $m[1];

        // A member WITH an active listing. $businessUrl is whatever the REAL
        // resolver returns under the current tenant/sector context.
        $user = User::factory()->create();
        BusinessListing::factory()->create([
            'user_id' => $user->id,
            'business_name' => 'Everest Store',
        ]);

        $listing = MemberBusinessListingResolver::listingFor($user->fresh());
        $this->assertNotNull($listing, 'guard: the member must have an active listing, so only the module gate can hide the link');

        $businessUrl = MemberBusinessListingResolver::urlFor($listing);

        $template = "@if ({$condition})\nLINK_SHOWN\n@else\nLINK_HIDDEN\n@endif";

        return Blade::render($template, ['businessUrl' => $businessUrl]);
    }

    public function test_business_link_hidden_when_directory_out_of_sector(): void
    {
        $this->assertTrue(
            \Illuminate\Support\Facades\Route::has('public.business-directory.show'),
            'guard: the route is registered globally, so Route::has alone would keep the link',
        );

        $this->installBusinessDirectory();
        // deliberately NOT added to the sector

        $this->assertFalse(
            Settings::isModuleEnabled('business_directory'),
            'guard: business_directory must be sector-gated off',
        );

        $rendered = $this->renderGate();
        $this->assertStringContainsString('LINK_HIDDEN', $rendered);
        $this->assertStringNotContainsString('LINK_SHOWN', $rendered);
    }

    public function test_business_link_shown_when_directory_in_sector_and_has_business(): void
    {
        $this->installBusinessDirectory();
        $this->addToSector();

        $this->assertTrue(
            Settings::isModuleEnabled('business_directory'),
            'guard: business_directory must be enabled (installed + in-sector)',
        );

        $this->assertStringContainsString('LINK_SHOWN', $this->renderGate());
    }
}
