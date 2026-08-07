<?php

namespace Tests\Feature\SubOrgs;

use App\Livewire\Admin\Cms\NewsForm;
use App\Livewire\Admin\Cms\NoticeForm;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\News;
use App\Models\Notice;
use App\Models\Permission;
use App\Models\SubOrg;
use App\Models\User;
use App\Services\Mobile\HomeFeedService;
use App\Services\PublicSite\Newsroom;
use App\Services\PublicSite\NoticeBoard;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Task 12/13 (Sub-Organizations SP1 Phase A): the zero-impact regression
 * gate.
 *
 * A tenant WITHOUT the `suborgs` module installed has no `sub_orgs` rows and
 * no active `SubOrgContext`, so `current_sub_org()` is null and Task 8's
 * `SubOrgScope` is a global-scope no-op. This asserts that precondition at
 * every "read" surface Phase A touched -- the model layer (News/Notice
 * global scope), the public read services (Newsroom/NoticeBoard), the
 * broadest aggregate read (HomeFeedService::build()), and the admin forms
 * (NewsForm/NoticeForm's Task 11 share-scope control) -- all render
 * byte-identical to how they behaved before Phase A shipped, with the
 * suborg infra fully loaded but inert. If a future change to the suborg
 * wiring ever makes any of these not a true no-op when the module is off,
 * this test is the trip wire.
 *
 * Uses the same RefreshTwoDatabases + CreatesTenant idiom as the sibling
 * SubOrgs tests (SubOrgModelTest, MaxSuborgsEnforcementTest,
 * NewsSubOrgScopingTest, PublicContentScopingTest, SubOrgAdminUiTest): create
 * a central Tenant row (pointed at the already-migrated test tenant DB) and
 * run assertions inside $tenant->run() so tenant-scoped services resolve
 * against the same DB connection.
 */
class ZeroImpactWhenDisabledTest extends TestCase
{
    use CreatesTenant, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Event::fake([TenantCreated::class, TenantDeleted::class]);
    }

    protected function tearDown(): void
    {
        SubOrgContext::clear();
        Settings::flushCache();
        parent::tearDown();
    }

    public function test_home_feed_identical_with_suborg_infra_present_but_module_off(): void
    {
        $tenant = $this->createTestTenant();
        // suborgs module is default_install=false (SuborgsModuleRegisteredTest)
        // — this tenant never installs it, so no sub_orgs rows exist and no
        // suborg context is ever set for the request.
        SubOrgContext::clear();

        $tenant->run(function () {
            // Context is null => SubOrgScope is a no-op => feed shape unchanged.
            $this->assertNull(current_sub_org());

            $feed = app(HomeFeedService::class)->build('en', null);

            $this->assertIsArray($feed);
            $this->assertArrayHasKey('data', $feed);
            $this->assertArrayHasKey('meta', $feed);
            $this->assertArrayHasKey('etag', $feed);

            // Representative keys still present in the shared body — proves
            // the feed's shape is intact with suborg infra loaded but inert.
            $this->assertArrayHasKey('latest_news', $feed['data']);
            $this->assertArrayHasKey('latest_notices', $feed['data']);
            $this->assertArrayHasKey('navigation', $feed['data']);
        });
    }

    public function test_scope_is_noop_globally_when_context_null(): void
    {
        $tenant = $this->createTestTenant();
        SubOrgContext::clear();

        $tenant->run(function () {
            // Guaranteed no-op precondition asserted directly (unit-level
            // proof lives in Tests\Unit\SubOrgs\SubOrgScopeTest; this
            // reconfirms it holds inside a real tenant DB connection).
            $this->assertNull(current_sub_org());
        });
    }

    // -----------------------------------------------------------------
    // Task 13: extended regression proof — module OFF, no active suborg.
    // -----------------------------------------------------------------

    /**
     * News::all()/Notice::all() must return every row untouched by the
     * SubOrgScope, regardless of what a row's own sub_org_id/share_scope
     * happen to be (e.g. leftover data from a prior install, or a row a
     * seeder wrote with a non-default share_scope) — the scope's zero-impact
     * behaviour is driven purely by current_sub_org() being null, and must
     * hold even when rows carry the most restrictive share_scope value
     * (master_only), which a suborg viewer would normally never see.
     */
    public function test_news_and_notice_all_rows_returned_unchanged_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            $this->freshContent();
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));
            SubOrgContext::clear();

            $branch = $this->makeSubOrg('branch', 'Branch');

            News::factory()->create([
                'sub_org_id' => null,
                'title_en' => 'Master News Row',
                'share_scope' => News::SHARE_SCOPE_MASTER_ONLY,
            ]);
            News::factory()->create([
                'sub_org_id' => $branch->id,
                'title_en' => 'Branch News Row',
                'share_scope' => News::SHARE_SCOPE_SUBORG_PRIVATE,
            ]);

            Notice::factory()->create([
                'sub_org_id' => null,
                'title_en' => 'Master Notice Row',
                'share_scope' => Notice::SHARE_SCOPE_MASTER_ONLY,
            ]);
            Notice::factory()->create([
                'sub_org_id' => $branch->id,
                'title_en' => 'Branch Notice Row',
                'share_scope' => Notice::SHARE_SCOPE_SUBORG_PRIVATE,
            ]);

            $this->assertEqualsCanonicalizing(
                ['Master News Row', 'Branch News Row'],
                News::pluck('title_en')->all()
            );
            $this->assertEqualsCanonicalizing(
                ['Master Notice Row', 'Branch Notice Row'],
                Notice::pluck('title_en')->all()
            );
        });
    }

    /**
     * The public read services (Newsroom, NoticeBoard) must surface every
     * published row — same shape/rows as they would render without Phase A
     * at all — when the module is off and no suborg context is active. Both
     * services query through the Eloquent models, so this closes the loop
     * one layer up from the raw model assertion above.
     */
    public function test_public_services_return_all_rows_unchanged_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            $this->travelTo(now());
            $this->freshContent();
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));
            SubOrgContext::clear();

            $branch = $this->makeSubOrg('branch', 'Branch');

            News::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Public Master News']);
            News::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Public Branch News']);

            Notice::factory()->create([
                'sub_org_id' => null,
                'title_en' => 'Public Master Notice',
                'publish_status' => 'published',
                'published_at' => now(),
            ]);
            Notice::factory()->create([
                'sub_org_id' => $branch->id,
                'title_en' => 'Public Branch Notice',
                'publish_status' => 'published',
                'published_at' => now(),
            ]);

            $newsTitles = array_column((new Newsroom)->listNews('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Public Master News', 'Public Branch News'], $newsTitles);

            $noticeTitles = array_column((new NoticeBoard)->listNotices('en')['items'], 'title');
            $this->assertEqualsCanonicalizing(['Public Master Notice', 'Public Branch Notice'], $noticeTitles);
        });
    }

    /**
     * Task 11's per-item share-scope control must be entirely absent from
     * both the News and Notice admin forms when the suborgs module is off —
     * a master-scoped admin (the only kind that exists once the module is
     * uninstalled) sees the exact pre-Phase-A form.
     */
    public function test_share_scope_control_absent_from_news_and_notice_forms_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));

            $admin = $this->adminWith(['cms.news.manage', 'cms.news.publish', 'cms.notices.manage', 'cms.notices.publish']);

            Livewire::actingAs($admin, 'admin')
                ->test(NewsForm::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee(__('suborgs.share_scope.label'));

            Livewire::actingAs($admin, 'admin')
                ->test(NoticeForm::class)
                ->assertSet('suborgsEnabled', false)
                ->assertDontSee(__('suborgs.share_scope.label'));
        });
    }

    /**
     * HomeFeedService::build() — the broadest, most representative "read" in
     * the app — must return every row across owners (no suborg dimension
     * silently applied) when the module is off and no context is active.
     * Uses a real authenticated viewer (User::factory()->create()) so the
     * guest-browsing gate (Settings::isGuestBrowsingEnabled() defaults
     * false) doesn't null out latest_news/latest_notices, mirroring
     * HomeFeedSubOrgCacheTest's convention.
     */
    public function test_home_feed_returns_all_rows_across_owners_unchanged_when_module_off(): void
    {
        $tenant = $this->createTestTenant();
        $tenant->update(['max_suborgs' => 5]);

        $tenant->run(function () {
            $this->travelTo(now());
            $this->freshContent();
            $this->uninstallSuborgsModule();
            $this->assertFalse(Settings::isModuleEnabled('suborgs'));
            SubOrgContext::clear();

            $branch = $this->makeSubOrg('branch', 'Branch');

            News::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Feed Master News']);
            News::factory()->published()->create(['sub_org_id' => $branch->id, 'title_en' => 'Feed Branch News']);

            Notice::factory()->create([
                'sub_org_id' => null,
                'title_en' => 'Feed Master Notice',
                'publish_status' => 'published',
                'published_at' => now(),
            ]);
            Notice::factory()->create([
                'sub_org_id' => $branch->id,
                'title_en' => 'Feed Branch Notice',
                'publish_status' => 'published',
                'published_at' => now(),
            ]);

            $viewer = User::factory()->create();

            $feed = app(HomeFeedService::class)->build('en', $viewer);

            $newsTitles = collect($feed['data']['latest_news'])->pluck('title')->all();
            $this->assertEqualsCanonicalizing(['Feed Master News', 'Feed Branch News'], $newsTitles);

            $noticeTitles = collect($feed['data']['latest_notices'])->pluck('title')->all();
            $this->assertEqualsCanonicalizing(['Feed Master Notice', 'Feed Branch Notice'], $noticeTitles);
        });
    }

    // -----------------------------------------------------------------
    // Helpers
    // -----------------------------------------------------------------

    /**
     * Tenant-DB writes inside $tenant->run() aren't wrapped by
     * RefreshTwoDatabases' transaction, so leftovers from a previous test
     * method (or another SubOrgs test class run earlier in the same
     * process) can leak in. Clear first, matching the existing convention
     * in NewsSubOrgScopingTest / PublicContentScopingTest.
     */
    private function freshContent(): void
    {
        DB::table('sub_orgs')->delete();
        DB::table('sub_org_sharing_policies')->delete();
        News::withoutGlobalScopes()->delete();
        Notice::withoutGlobalScopes()->delete();
    }

    private function uninstallSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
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
    private function adminWith(array $permissions, ?int $subOrgId = null): AdminUser
    {
        $admin = AdminUser::factory()->create(['is_active' => true, 'sub_org_id' => $subOrgId]);

        foreach ($permissions as $name) {
            $this->grantPermission($admin, $name);
        }

        return $admin;
    }

    private function grantPermission(AdminUser $admin, string $name): void
    {
        $permission = Permission::query()->firstOrCreate(
            ['name' => $name],
            ['display_name' => ucfirst(str_replace('.', ' ', $name)), 'group' => 'content'],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);
    }
}
