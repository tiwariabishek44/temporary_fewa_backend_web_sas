<?php

namespace Tests\Feature\SubOrgs;

use App\Livewire\Admin\Activities\ActivityForm;
use App\Livewire\Admin\AdBanner\AdBannerManagerPage;
use App\Livewire\Admin\Announcements\AnnouncementBannerManager;
use App\Livewire\Admin\Cms\AppSliderForm;
use App\Livewire\Admin\Cms\EventForm;
use App\Livewire\Admin\Cms\PressReleaseForm;
use App\Livewire\Admin\Downloads\DownloadForm;
use App\Livewire\Admin\Media\AlbumForm;
use App\Models\Activity;
use App\Models\AdBanner;
use App\Models\AdminUser;
use App\Models\AnnouncementBanner;
use App\Models\AppSetting;
use App\Models\Banner;
use App\Models\BannerSlot;
use App\Models\BannerSlotAssignment;
use App\Models\Download;
use App\Models\Event;
use App\Models\MediaAlbum;
use App\Models\Permission;
use App\Models\ModuleSector;
use App\Models\PressRelease;
use App\Models\Sector;
use App\Models\SubOrg;
use App\Models\User;
use App\Services\Mobile\HomeFeedService;
use App\Services\PublicSite\DownloadCenter;
use App\Services\PublicSite\EventBoard;
use App\Services\PublicSite\MediaGallery;
use App\Services\PublicSite\PressRoom;
use App\Support\Content\BannerFeedService;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 22 (final, Sub-Orgs SP1 Phase B): the zero-impact regression WRAP for
 * every model Phase B touched -- Event/PressRelease/Activity/MediaAlbum/
 * Download/Banner/AnnouncementBanner/AdBanner (Tasks 14-19).
 *
 * Mirrors `ZeroImpactWhenDisabledTest` (Phase A, Tasks 12/13 -- News/Notice)
 * and `PhaseDZeroImpactTest` (nested-host, Phase D) exactly, applied to the
 * whole Phase B content surface: with the `suborgs` module OFF and no active
 * `SubOrgContext`, `current_sub_org()` is null, so every Phase B model's
 * `BelongsToSubOrg` global scope (Tasks 14-19) is a true no-op --
 * `Model::all()`/`pluck()` returns every row regardless of a row's own
 * `sub_org_id`/`share_scope` (even the most restrictive `master_only`), the
 * public read services those tasks touched (`EventBoard`/`PressRoom`/
 * `MediaGallery`/`DownloadCenter`/`BannerFeedService`, plus the three models
 * with NO dedicated cache/service layer -- `Activity`/`AnnouncementBanner`/
 * `AdBanner`, confirmed model-direct-query-only by
 * Activity/AnnouncementBanner/AdBannerSubOrgScopingTest's own "no caching
 * layer involved" tests) surface the same rows, the Task 14-19 per-item
 * share-scope admin-form control (`<x-admin.suborg-share-scope>`, gated by
 * each form's `$suborgsEnabled` property) is entirely absent, and
 * `HomeFeedService::build()`'s two Phase B sections that actually render on
 * the home feed -- `upcoming_events`/`latest_press_releases`, per
 * `HomeFeedSubOrgCacheTest`'s docblock; the other six Phase B models have no
 * home-feed section of their own -- render unchanged.
 *
 * Uses the same `RefreshTwoDatabases` + `CreatesTenant` idiom as every other
 * SubOrgs Phase B test (EventSubOrgScopingTest, EventBoardSubOrgCacheTest,
 * ApiContentScopingTestPhaseB, etc.): create a central `Tenant` row and run
 * assertions inside `$tenant->run()` so tenant-scoped services resolve
 * against the same DB connection.
 */
class PhaseBZeroImpactTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        EventFacade::fake([TenantCreated::class, TenantDeleted::class]);
    }

    protected function tearDown(): void
    {
        SubOrgContext::clear();
        Settings::flushCache();
        parent::tearDown();
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * Tenant-DB writes inside $tenant->run() aren't wrapped by
     * RefreshTwoDatabases' transaction, so leftovers from a previous test
     * method (or another SubOrgs test class run earlier in the same
     * process) can leak in. Clear first, matching the established
     * convention (see NewsSubOrgScopingTest::freshNews() / every
     * Phase B *SubOrgScopingTest's freshXxx()).
     */
    private function freshPhaseBContent(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        DB::table('media_items')->delete();
        DB::table('banner_slot_assignments')->delete();
        DB::table('banner_slots')->delete();
        Event::withoutGlobalScopes()->delete();
        PressRelease::withoutGlobalScopes()->delete();
        Activity::withoutGlobalScopes()->delete();
        MediaAlbum::withoutGlobalScopes()->delete();
        Download::withoutGlobalScopes()->delete();
        Banner::withoutGlobalScopes()->delete();
        AnnouncementBanner::withoutGlobalScopes()->delete();
        AdBanner::withoutGlobalScopes()->delete();
    }

    private function uninstallSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
        Settings::flushCache();
    }

    /**
     * Enable a module for the current tenant. `events`/`press_releases` are
     * *specialty* modules (default_install=false), so passing
     * `Settings::isModuleEnabled()` inside a real `$tenant->run()` context
     * needs both the install-state mirror row AND a `module_sector` pivot
     * row for this tenant's sector, or `Tenant::sectorAllowsModule()` fails
     * closed. Mirrors HomeFeedSubOrgCacheTest::enableModule() exactly --
     * this is orthogonal to the `suborgs` module itself (which this test
     * class uninstalls), it's the two Phase B modules that must be ON for
     * HomeFeedService to render their sections at all.
     */
    private function enableModule(string $key, string $sectorKey = 'cooperative'): void
    {
        AppSetting::query()->updateOrCreate(['key' => "modules.{$key}"], ['value_bool' => true]);

        $sector = Sector::where('key', $sectorKey)->first();
        if ($sector) {
            ModuleSector::updateOrCreate(['sector_id' => $sector->id, 'module_key' => $key], []);
        }

        Settings::flushCache();
    }

    private function makeSubOrg(string $slug, string $name): SubOrg
    {
        return SubOrg::withoutEvents(fn () => SubOrg::create([
            'slug' => $slug,
            'name_en' => $name,
            'status' => SubOrg::STATUS_ACTIVE,
        ]));
    }

    /**
     * @param  list<string>  $permissions
     */
    private function adminWith(array $permissions): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true, 'sub_org_id' => null]);

        foreach ($permissions as $name) {
            $permission = Permission::query()->firstOrCreate(
                ['name' => $name],
                ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'content'],
            );

            $admin->permissions()->syncWithoutDetaching([$permission->id]);
        }

        return $admin;
    }

    // -----------------------------------------------------------------
    // 1) Model layer: Model::all()/pluck() unaffected by module-off state,
    //    even for a row carrying the most restrictive share_scope
    //    (master_only) alongside a suborg-owned (suborg_private) sibling.
    // -----------------------------------------------------------------

    public function test_all_phase_b_models_return_every_row_unchanged_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            $this->freshPhaseBContent();
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));
            SubOrgContext::clear();

            $branch = $this->makeSubOrg('branch', 'Branch');

            Event::factory()->create(['sub_org_id' => null, 'title_en' => 'Master Event', 'share_scope' => Event::SHARE_SCOPE_MASTER_ONLY]);
            Event::factory()->create(['sub_org_id' => $branch->id, 'title_en' => 'Branch Event', 'share_scope' => Event::SHARE_SCOPE_SUBORG_PRIVATE]);

            PressRelease::factory()->create(['sub_org_id' => null, 'title_en' => 'Master Press Release', 'share_scope' => PressRelease::SHARE_SCOPE_MASTER_ONLY]);
            PressRelease::factory()->create(['sub_org_id' => $branch->id, 'title_en' => 'Branch Press Release', 'share_scope' => PressRelease::SHARE_SCOPE_SUBORG_PRIVATE]);

            Activity::factory()->create(['sub_org_id' => null, 'title_en' => 'Master Activity', 'share_scope' => Activity::SHARE_SCOPE_MASTER_ONLY]);
            Activity::factory()->create(['sub_org_id' => $branch->id, 'title_en' => 'Branch Activity', 'share_scope' => Activity::SHARE_SCOPE_SUBORG_PRIVATE]);

            MediaAlbum::factory()->create(['sub_org_id' => null, 'title_en' => 'Master Album', 'share_scope' => MediaAlbum::SHARE_SCOPE_MASTER_ONLY]);
            MediaAlbum::factory()->create(['sub_org_id' => $branch->id, 'title_en' => 'Branch Album', 'share_scope' => MediaAlbum::SHARE_SCOPE_SUBORG_PRIVATE]);

            Download::factory()->create(['sub_org_id' => null, 'title_en' => 'Master Download', 'share_scope' => Download::SHARE_SCOPE_MASTER_ONLY]);
            Download::factory()->create(['sub_org_id' => $branch->id, 'title_en' => 'Branch Download', 'share_scope' => Download::SHARE_SCOPE_SUBORG_PRIVATE]);

            Banner::factory()->create(['sub_org_id' => null, 'title_en' => 'Master Banner', 'share_scope' => Banner::SHARE_SCOPE_MASTER_ONLY]);
            Banner::factory()->create(['sub_org_id' => $branch->id, 'title_en' => 'Branch Banner', 'share_scope' => Banner::SHARE_SCOPE_SUBORG_PRIVATE]);

            AnnouncementBanner::factory()->create(['sub_org_id' => null, 'title' => 'Master Announcement', 'share_scope' => AnnouncementBanner::SHARE_SCOPE_MASTER_ONLY]);
            AnnouncementBanner::factory()->create(['sub_org_id' => $branch->id, 'title' => 'Branch Announcement', 'share_scope' => AnnouncementBanner::SHARE_SCOPE_SUBORG_PRIVATE]);

            AdBanner::factory()->create(['sub_org_id' => null, 'title' => 'Master Ad Banner', 'share_scope' => AdBanner::SHARE_SCOPE_MASTER_ONLY]);
            AdBanner::factory()->create(['sub_org_id' => $branch->id, 'title' => 'Branch Ad Banner', 'share_scope' => AdBanner::SHARE_SCOPE_SUBORG_PRIVATE]);

            $this->assertEqualsCanonicalizing(['Master Event', 'Branch Event'], Event::pluck('title_en')->all());
            $this->assertEqualsCanonicalizing(['Master Press Release', 'Branch Press Release'], PressRelease::pluck('title_en')->all());
            $this->assertEqualsCanonicalizing(['Master Activity', 'Branch Activity'], Activity::pluck('title_en')->all());
            $this->assertEqualsCanonicalizing(['Master Album', 'Branch Album'], MediaAlbum::pluck('title_en')->all());
            $this->assertEqualsCanonicalizing(['Master Download', 'Branch Download'], Download::pluck('title_en')->all());
            $this->assertEqualsCanonicalizing(['Master Banner', 'Branch Banner'], Banner::pluck('title_en')->all());
            $this->assertEqualsCanonicalizing(['Master Announcement', 'Branch Announcement'], AnnouncementBanner::pluck('title')->all());
            $this->assertEqualsCanonicalizing(['Master Ad Banner', 'Branch Ad Banner'], AdBanner::pluck('title')->all());
        });
    }

    // -----------------------------------------------------------------
    // 2) Public read-service layer: every Phase B public read surface
    //    (cached service, or direct model query where no cache layer
    //    exists) returns every published/live row across owners.
    // -----------------------------------------------------------------

    public function test_all_phase_b_public_services_return_all_rows_unchanged_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            $this->travelTo(now());
            $this->freshPhaseBContent();
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));
            SubOrgContext::clear();

            $branch = $this->makeSubOrg('branch', 'Branch');

            // EventBoard
            Event::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Public Master Event']);
            Event::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Public Branch Event']);

            // PressRoom
            PressRelease::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Public Master Press Release']);
            PressRelease::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Public Branch Press Release']);

            // PublicActivitiesController (no dedicated service/cache -- direct model query)
            Activity::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Public Master Activity']);
            Activity::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Public Branch Activity']);

            // MediaGallery
            MediaAlbum::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Public Master Album']);
            MediaAlbum::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Public Branch Album']);

            // DownloadCenter
            Download::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Public Master Download']);
            Download::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Public Branch Download']);

            // BannerFeedService (reaches Banner only through BannerSlotAssignment)
            $slot = BannerSlot::query()->create([
                'code' => 'phaseb_zero_impact_slot',
                'name_en' => 'Phase B Zero Impact Slot',
                'max_items' => 10,
                'is_active' => true,
            ]);
            $masterBanner = Banner::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Public Master Banner']);
            $branchBanner = Banner::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Public Branch Banner']);
            foreach ([$masterBanner, $branchBanner] as $i => $banner) {
                BannerSlotAssignment::query()->create([
                    'banner_id' => $banner->id,
                    'banner_slot_id' => $slot->id,
                    'weight' => 100,
                    'order_index' => $i * 10,
                    'is_active' => true,
                ]);
            }

            // AnnouncementController (no dedicated service/cache -- direct model query)
            AnnouncementBanner::factory()->live()->create(['sub_org_id' => null, 'title' => 'Public Master Announcement']);
            AnnouncementBanner::factory()->live()->create(['sub_org_id' => $branch->id, 'title' => 'Public Branch Announcement']);

            // AdBannerController (no dedicated service/cache -- direct model query)
            AdBanner::factory()->create(['sub_org_id' => null, 'title' => 'Public Master Ad Banner']);
            AdBanner::factory()->create(['sub_org_id' => $branch->id, 'title' => 'Public Branch Ad Banner']);

            $eventTitles = array_column((new EventBoard)->listEvents('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Public Master Event', 'Public Branch Event'], $eventTitles);

            $pressTitles = array_column((new PressRoom)->listPressReleases('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Public Master Press Release', 'Public Branch Press Release'], $pressTitles);

            $activityTitles = Activity::published()->pluck('title_en')->all();
            $this->assertEqualsCanonicalizing(['Public Master Activity', 'Public Branch Activity'], $activityTitles);

            $albumTitles = array_column((new MediaGallery)->listAlbums('en', featuredFirst: true)['items'], 'title');
            $this->assertEqualsCanonicalizing(['Public Master Album', 'Public Branch Album'], $albumTitles);

            $downloadTitles = array_column((new DownloadCenter)->listDownloads('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Public Master Download', 'Public Branch Download'], $downloadTitles);

            $bannerTitles = (new BannerFeedService)->publishedBannersForSlot('phaseb_zero_impact_slot')['banners']->pluck('title_en')->all();
            $this->assertEqualsCanonicalizing(['Public Master Banner', 'Public Branch Banner'], $bannerTitles);

            $announcementTitles = AnnouncementBanner::query()->live()->pluck('title')->all();
            $this->assertEqualsCanonicalizing(['Public Master Announcement', 'Public Branch Announcement'], $announcementTitles);

            $adBannerTitles = AdBanner::query()
                ->activeAt()
                ->forTargetPage(AdBanner::PAGE_HOME)
                ->where('show_on_mobile', true)
                ->pluck('title')
                ->all();
            $this->assertEqualsCanonicalizing(['Public Master Ad Banner', 'Public Branch Ad Banner'], $adBannerTitles);
        });
    }

    // -----------------------------------------------------------------
    // 3) Admin form layer: the Task 14-19 per-item share-scope control
    //    (<x-admin.suborg-share-scope>, gated by $suborgsEnabled) is
    //    entirely absent from every Phase B admin form when the module
    //    is off -- a master-scoped admin (the only kind that exists once
    //    the module is uninstalled) sees the exact pre-Phase-B form.
    // -----------------------------------------------------------------

    public function test_share_scope_control_absent_from_every_phase_b_form_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));

            $label = __('suborgs.share_scope.label');

            $eventAdmin = $this->adminWith(['cms.events.manage', 'cms.events.publish']);
            Livewire::actingAs($eventAdmin, 'admin')
                ->test(EventForm::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee($label);

            $pressAdmin = $this->adminWith(['cms.press_releases.manage', 'cms.press_releases.publish']);
            Livewire::actingAs($pressAdmin, 'admin')
                ->test(PressReleaseForm::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee($label);

            $activityAdmin = $this->adminWith(['activities.manage']);
            Livewire::actingAs($activityAdmin, 'admin')
                ->test(ActivityForm::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee($label);

            $albumAdmin = $this->adminWith(['media.manage', 'media.publish']);
            Livewire::actingAs($albumAdmin, 'admin')
                ->test(AlbumForm::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee($label);

            $downloadAdmin = $this->adminWith(['downloads.manage']);
            Livewire::actingAs($downloadAdmin, 'admin')
                ->test(DownloadForm::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee($label);

            $bannerAdmin = $this->adminWith(['cms.app-slider.manage']);
            Livewire::actingAs($bannerAdmin, 'admin')
                ->test(AppSliderForm::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee($label);

            $announcementAdmin = $this->adminWith(['announcement_banner.view', 'announcement_banner.manage']);
            Livewire::actingAs($announcementAdmin, 'admin')
                ->test(AnnouncementBannerManager::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee($label);

            $adBannerAdmin = $this->adminWith(['ad_banner.view', 'ad_banner.manage']);
            Livewire::actingAs($adBannerAdmin, 'admin')
                ->test(AdBannerManagerPage::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee($label);
        });
    }

    // -----------------------------------------------------------------
    // 4) HomeFeedService: the two Phase B sections that actually render
    //    on the home feed (upcoming_events / latest_press_releases) are
    //    unaffected -- every owner's rows appear, mirroring
    //    ZeroImpactWhenDisabledTest's News/Notice equivalent.
    // -----------------------------------------------------------------

    public function test_home_feed_phase_b_sections_return_all_rows_across_owners_unchanged_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            $this->travelTo(now());
            $this->freshPhaseBContent();
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));
            $this->enableModule('events');
            $this->enableModule('press_releases');
            SubOrgContext::clear();

            $branch = $this->makeSubOrg('branch', 'Branch');

            Event::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Feed Master Event']);
            Event::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Feed Branch Event']);

            PressRelease::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Feed Master Press Release']);
            PressRelease::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Feed Branch Press Release']);

            $viewer = User::factory()->create();

            $feed = app(HomeFeedService::class)->build('en', $viewer);

            $eventTitles = collect($feed['data']['upcoming_events'])->pluck('title')->all();
            $this->assertEqualsCanonicalizing(['Feed Master Event', 'Feed Branch Event'], $eventTitles);

            $pressTitles = collect($feed['data']['latest_press_releases'])->pluck('title')->all();
            $this->assertEqualsCanonicalizing(['Feed Master Press Release', 'Feed Branch Press Release'], $pressTitles);
        });
    }
}
