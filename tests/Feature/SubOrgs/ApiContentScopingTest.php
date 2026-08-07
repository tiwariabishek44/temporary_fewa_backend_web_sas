<?php

namespace Tests\Feature\SubOrgs;

use App\Models\AppSetting;
use App\Models\News;
use App\Models\Notice;
use App\Models\SubOrg;
use App\Support\Settings\Settings;
use App\Support\SubOrgs\SubOrgContext;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Task 9 (Sub-Orgs SP1 Phase A): `/api/v1/news` and `/api/v1/notices` must
 * return gate-scoped items for the active suborg. `IdentifySubOrg` (host-
 * based) doesn't run on the tenant API route group -- nested-host routing
 * into it is Phase D -- so `ResolveSubOrgFromHeader` is the interim dev/test
 * hook: an `X-Sub-Org` header, consulted ONLY when the suborgs module is
 * enabled and the value names a real ACTIVE SubOrg.
 *
 * HTTP-smokes the real routes (module gate -> NewsController/NoticeController
 * -> Newsroom/NoticeBoard -> the SubOrgScope global scope from Tasks 6-7),
 * stripping the tenancy-by-domain middleware since this harness has no real
 * tenant domain to resolve against -- mirrors SubOrgAdminUiTest's HTTP-smoke
 * setup (see reference_livewire_fullpage_testing_gap /
 * feedback_tenant_api_tests_404_locally in project memory: getJson('/api/v1/*')
 * 404s here without a real tenant domain, so tenancy-by-domain is stripped
 * exactly like the admin HTTP-smoke tests already do).
 */
class ApiContentScopingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        // A full getJson() request through the (stripped) tenant route group
        // reconnects the DB mid-request, which breaks RefreshTwoDatabases's
        // per-test transaction wrapping -- rows written here COMMIT for real
        // and leak across methods (and would pollute other test classes).
        // Hard-delete the content tables at both ends of every test, matching
        // the DB::table(...)->delete() convention every other SubOrgs test
        // uses for the same tenant-connection-isolation gap.
        $this->cleanContentTables();

        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        $this->cleanContentTables();
        SubOrgContext::clear();
        Settings::flushCache();
        parent::tearDown();
    }

    private function cleanContentTables(): void
    {
        DB::table('news')->delete();
        DB::table('notices')->delete();
        DB::table('sub_orgs')->delete();
    }

    private function installSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => true]);
        Settings::flushCache();
    }

    private function uninstallSuborgsModule(): void
    {
        AppSetting::query()->updateOrCreate(['key' => 'modules.suborgs'], ['value_bool' => false]);
        Settings::flushCache();
    }

    /**
     * These HTTP-smoke tests strip the tenancy-by-domain middleware, so
     * tenant() is null throughout and SubOrgObserver's cap check reads
     * max_suborgs as 0 -- tripping SubOrgLimitExceededException on the first
     * create. The suborg rows are incidental setup (we only need real, active
     * rows for the header to resolve against), so bypass the cap observer for
     * them exactly as P0's SubOrgAdminUiTest does for the same reason.
     */
    private function makeSubOrg(string $slug, string $name, string $status = 'active'): SubOrg
    {
        return SubOrg::withoutEvents(
            fn () => SubOrg::create(['slug' => $slug, 'name_en' => $name, 'status' => $status])
        );
    }

    /** @return array{0: SubOrg, 1: SubOrg} */
    private function seedMasterUaeJapanNews(): array
    {
        $uae = $this->makeSubOrg('uae', 'UAE');
        $jpn = $this->makeSubOrg('jpn', 'Japan');

        News::factory()->published()->create(['sub_org_id' => null, 'title_en' => 'Master news']);
        News::factory()->published()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE news']);
        News::factory()->published()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan news']);

        return [$uae, $jpn];
    }

    public function test_no_header_returns_all_news_unchanged(): void
    {
        $this->installSuborgsModule();
        $this->seedMasterUaeJapanNews();

        $response = $this->getJson('/api/v1/news');

        $response->assertOk();
        $titles = collect($response->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master news', 'UAE news', 'Japan news'], $titles);
    }

    public function test_header_with_module_off_is_ignored(): void
    {
        $this->uninstallSuborgsModule();
        $this->seedMasterUaeJapanNews();

        $response = $this->getJson('/api/v1/news', ['X-Sub-Org' => 'uae']);

        $response->assertOk();
        $titles = collect($response->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master news', 'UAE news', 'Japan news'], $titles);
    }

    public function test_header_with_module_on_scopes_to_master_and_named_suborg(): void
    {
        $this->installSuborgsModule();
        $this->seedMasterUaeJapanNews();

        $response = $this->getJson('/api/v1/news', ['X-Sub-Org' => 'uae']);

        $response->assertOk();
        $titles = collect($response->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master news', 'UAE news'], $titles);
        $this->assertNotContains('Japan news', $titles);
    }

    public function test_unknown_suborg_slug_in_header_is_ignored(): void
    {
        $this->installSuborgsModule();
        $this->seedMasterUaeJapanNews();

        $response = $this->getJson('/api/v1/news', ['X-Sub-Org' => 'does-not-exist']);

        $response->assertOk();
        $titles = collect($response->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master news', 'UAE news', 'Japan news'], $titles);
    }

    public function test_suspended_suborg_slug_in_header_is_ignored(): void
    {
        $this->installSuborgsModule();
        $this->seedMasterUaeJapanNews();
        SubOrg::where('slug', 'uae')->update(['status' => 'suspended']);

        $response = $this->getJson('/api/v1/news', ['X-Sub-Org' => 'uae']);

        $response->assertOk();
        $titles = collect($response->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master news', 'UAE news', 'Japan news'], $titles);
    }

    public function test_notices_endpoint_also_scopes_via_header(): void
    {
        $this->installSuborgsModule();
        $uae = $this->makeSubOrg('uae', 'UAE');
        $jpn = $this->makeSubOrg('jpn', 'Japan');

        Notice::factory()->create(['sub_org_id' => null, 'title_en' => 'Master notice', 'publish_status' => 'published', 'published_at' => now()]);
        Notice::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE notice', 'publish_status' => 'published', 'published_at' => now()]);
        Notice::factory()->create(['sub_org_id' => $jpn->id, 'title_en' => 'Japan notice', 'publish_status' => 'published', 'published_at' => now()]);

        $response = $this->getJson('/api/v1/notices', ['X-Sub-Org' => 'uae']);

        $response->assertOk();
        $titles = collect($response->json('data.items'))->pluck('title')->all();
        $this->assertEqualsCanonicalizing(['Master notice', 'UAE notice'], $titles);
        $this->assertNotContains('Japan notice', $titles);
    }

    public function test_is_master_flag_present_and_correct_on_news_items(): void
    {
        $this->installSuborgsModule();
        [$uae] = $this->seedMasterUaeJapanNews();

        $response = $this->getJson('/api/v1/news', ['X-Sub-Org' => $uae->slug]);

        $response->assertOk();
        $items = collect($response->json('data.items'))->keyBy('title');
        $this->assertTrue($items['Master news']['is_master']);
        $this->assertFalse($items['UAE news']['is_master']);
    }

    public function test_is_master_flag_present_on_notice_items(): void
    {
        $this->installSuborgsModule();
        DB::table('notices')->delete();
        $uae = $this->makeSubOrg('uae', 'UAE');
        Notice::factory()->create(['sub_org_id' => null, 'title_en' => 'Master notice', 'publish_status' => 'published', 'published_at' => now()]);
        Notice::factory()->create(['sub_org_id' => $uae->id, 'title_en' => 'UAE notice', 'publish_status' => 'published', 'published_at' => now()]);

        $response = $this->getJson('/api/v1/notices');

        $response->assertOk();
        $items = collect($response->json('data.items'))->keyBy('title');
        $this->assertTrue($items['Master notice']['is_master']);
        $this->assertFalse($items['UAE notice']['is_master']);
    }
}
