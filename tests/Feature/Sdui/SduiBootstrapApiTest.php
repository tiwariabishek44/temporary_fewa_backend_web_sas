<?php

namespace Tests\Feature\Sdui;

use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\AppSettingsSeeder;
use Database\Seeders\SduiFederationLayoutSeeder;
use Laravel\Sanctum\Sanctum;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The bootstrap endpoint — one call after login.
 *
 * `docs/manifest/fixture/bootstrap.json` in the Flutter repo is the contract.
 * The app parses that same file through its real models in
 * `test/core/sdui/fixture_contract_test.dart`. This is the mirror: two
 * implementations, one artifact. The `surface_type` divergence and the nav
 * vocabulary drift both happened because nothing ever *executed* the contract.
 *
 * Which is why this test now **reads that file** rather than hand-transcribing
 * its keys. It used to do the latter, and the fixture accordingly grew an
 * `org.tagline` that no backend code has ever emitted — the very drift the
 * fixture exists to prevent, sitting inside the fixture.
 */
class SduiBootstrapApiTest extends TestCase
{
    use RefreshDatabase;

    /** The contract, in the sibling Flutter repo. */
    private const FIXTURE = '../docs/manifest/fixture/bootstrap.json';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([PreventAccessFromCentralDomains::class, InitializeTenancyByDomainOrSubdomain::class]);

        // The SDUI layout tables live on the `central` connection, so we need a
        // tenant identity without a per-tenant database switch.
        config(['tenancy.bootstrappers' => []]);
    }

    /**
     * The fixture, with its `_comment` annotations stripped at every depth.
     *
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $path = base_path(self::FIXTURE);

        if (! is_file($path)) {
            $this->markTestSkipped('The Flutter repo is not checked out beside this one; the contract fixture is unreachable.');
        }

        return $this->stripComments(json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR));
    }

    private function stripComments(mixed $node): mixed
    {
        if (! is_array($node)) {
            return $node;
        }

        $stripped = [];
        foreach ($node as $key => $value) {
            if ($key === '_comment') {
                continue;
            }
            $stripped[$key] = $this->stripComments($value);
        }

        return $stripped;
    }

    /**
     * Every key the fixture declares must be served. Schemas are additive-only,
     * so the server may send *more* — a nav tab carries an advisory `label` the
     * fixture omits and the app ignores. It may never send less: the fixture is
     * the app's stated dependency.
     *
     * @param  array<string, mixed>  $expected
     * @param  array<string, mixed>  $actual
     */
    private function assertServesEveryKeyIn(array $expected, array $actual, string $path): void
    {
        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey($key, $actual, "the contract declares {$path}.{$key}, and nothing serves it");

            if (is_array($value) && ! array_is_list($value)) {
                $this->assertIsArray($actual[$key]);
                $this->assertServesEveryKeyIn($value, $actual[$key], "{$path}.{$key}");
            }
        }
    }

    /** Also signs in: bootstrap runs immediately after login, and home is auth-only. */
    private function tenantWithLayout(?string $layoutKey): Tenant
    {
        $tenant = Tenant::create([
            'id' => 't-namf',
            'name' => 'NAMF',
            'slug' => 'namf',
            'admin_email' => 'admin@namf.example.com',
            'admin_name' => 'Admin',
            'status' => 'active',
        ]);

        if ($layoutKey !== null) {
            $tenant->platform_settings = ['sdui' => ['layout_key' => $layoutKey]];
            $tenant->save();
        }

        tenancy()->initialize($tenant);

        Sanctum::actingAs(User::factory()->create());

        return $tenant;
    }

    public function test_an_unauthenticated_request_is_rejected(): void
    {
        $this->seed(SduiFederationLayoutSeeder::class);

        $this->bootstrap()->assertStatus(401);
    }

    private function bootstrap(array $headers = ['X-App-Version' => '1.4.0'], ?string $lang = null)
    {
        $query = $lang === null ? '' : '?lang='.$lang;

        return $this->getJson('/api/v1/app/bootstrap'.$query, $headers);
    }

    public function test_the_locale_channel_is_lang_and_not_accept_language(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        // `routes/tenant-api.php`: `?lang=en|ne` is canonical, and
        // `Accept-Language` is intentionally NOT honoured, for cache-key reasons.
        // The app sent the header for a week — on the contract fixture's word —
        // and every Nepali viewer got `meta.locale: en` around English content.
        $this->assertSame('ne', $this->bootstrap(lang: 'ne')->assertOk()->json('meta.locale'));

        $withHeader = $this->bootstrap(['X-App-Version' => '1.4.0', 'Accept-Language' => 'ne']);
        $this->assertSame(
            config('app.locale'),
            $withHeader->assertOk()->json('meta.locale'),
            'Accept-Language must remain a no-op. If this ever passes as `ne`, somebody added middleware — update docs/20-architecture/api_conventions.md first.',
        );
    }

    public function test_bootstrap_matches_the_contract_shape(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $response = $this->bootstrap()->assertOk();

        // Envelope. NOT {success, ..., errors} — that comment in
        // routes/tenant-api.php and in CLAUDE.md has always been wrong.
        $this->assertSame(['data', 'meta', 'error'], array_keys($response->json()));
        $this->assertNull($response->json('error'));

        // Exactly these four keys, and no more.
        $this->assertSame(['org', 'update', 'nav', 'home'], array_keys($response->json('data')));
    }

    public function test_bootstrap_serves_every_field_the_contract_fixture_declares(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $fixture = $this->fixture();
        $response = $this->bootstrap()->assertOk()->json();

        // The envelope, then org / update / nav / home — read from the file the
        // app renders, not from a list somebody typed here.
        $this->assertSame(array_keys($fixture), array_keys($response));
        $this->assertServesEveryKeyIn($fixture['data'], $response['data'], 'data');

        // Lists need their own check: the fixture's nav tabs and home sections
        // pin *entry shape*, not the entries themselves — those are tenant data.
        $this->assertNotEmpty($response['data']['nav']['tabs']);
        foreach ($response['data']['nav']['tabs'] as $tab) {
            $this->assertServesEveryKeyIn($fixture['data']['nav']['tabs'][0], $tab, 'data.nav.tabs[]');
        }

        $this->assertNotEmpty($response['data']['home']['sections']);
        foreach ($response['data']['home']['sections'] as $section) {
            $this->assertSame(['widget', 'data'], array_keys($section));
        }
    }

    public function test_no_app_owned_chrome_travels_on_the_wire(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $manifest = new \App\Support\Sdui\SduiManifest;
        $sections = $this->bootstrap()->assertOk()->json('data.home.sections');

        $stripped = 0;
        foreach ($sections as $section) {
            foreach ($manifest->appOwnedFields($section['widget']) as $field) {
                $this->assertArrayNotHasKey(
                    $field,
                    $section['data'],
                    "{$section['widget']}.{$field} is filled_by: app — the app owns and localises it",
                );
                $stripped++;
            }
        }

        $this->assertGreaterThan(0, $stripped, 'the manifest declares no app-owned chrome at all');
    }

    public function test_the_contract_fixture_declares_nothing_the_wire_forbids(): void
    {
        // Guards the fixture itself. It is executable on both sides, so a stray
        // key here would be asserted into existence rather than caught.
        $data = $this->fixture()['data'];

        $this->assertSame(['org', 'update', 'nav', 'home'], array_keys($data));
        $this->assertArrayNotHasKey('layout', $data);
        $this->assertArrayNotHasKey('layout', $data['home']);
        $this->assertArrayNotHasKey('update', $data['home']);
    }

    public function test_no_layout_key_travels_the_wire_in_either_direction(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $data = $this->bootstrap()->assertOk()->json('data');

        // A layout is a superadmin authoring fiction. The app never learns its name.
        $this->assertArrayNotHasKey('layout', $data);
        $this->assertArrayNotHasKey('layout', $data['home']);
        $this->assertArrayNotHasKey('layout', $data['nav']);
    }

    public function test_the_update_verdict_is_app_level_never_nested_in_home(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $data = $this->bootstrap()->assertOk()->json('data');

        // An old app whose home fetch fails is exactly the app that must still
        // see the prompt. Gate the shell, not a screen.
        $this->assertArrayNotHasKey('update', $data['home']);
        $this->assertFalse($data['update']['available']);
        $this->assertSame('soft', $data['update']['type']);
    }

    public function test_a_version_filtered_nav_that_breaks_the_floor_is_a_hard_update(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        // The admin saved a valid five-tab nav. `home` now requires a newer app,
        // so this client would be served four tabs with no home. Degrading further
        // is wrong: block and make them update.
        config(['sdui.nav.home' => '9.0.0', 'sdui.store_url' => 'https://play.google.com/x']);

        $data = $this->bootstrap()->assertOk()->json('data');

        $this->assertNotContains('home', array_column($data['nav']['tabs'], 'id'));
        $this->assertTrue($data['update']['available']);
        $this->assertSame('hard', $data['update']['type']);
        $this->assertSame('https://play.google.com/x', $data['update']['store_url']);
    }

    public function test_the_served_nav_is_a_filtered_subset_that_still_meets_the_floor(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $data = $this->bootstrap()->assertOk()->json('data');
        $served = array_column($data['nav']['tabs'], 'id');

        // The admin saved five tabs. `training` and `business` are module-gated,
        // and those modules are off for this tenant — so they are not served. This
        // is the distinction that matters: the floor is validated on what an admin
        // SAVES, but must hold on what we SERVE.
        $saved = ['home', 'training', 'business', 'about', 'you'];
        $this->assertSame($served, array_values(array_intersect($saved, $served)), 'saved order preserved');
        $this->assertNotContains('training', $served);
        $this->assertNotContains('business', $served);

        // Floor still met, so this is not an update-gate situation.
        $this->assertContains('home', $served);
        $this->assertContains('you', $served);
        $this->assertGreaterThanOrEqual(3, count($served));
        $this->assertSame('soft', $data['update']['type']);
    }

    public function test_home_carries_widget_keywords_the_app_can_resolve(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $data = $this->bootstrap()->assertOk()->json('data');

        $this->assertSame('home', $data['home']['screen']);
        $this->assertSame('hero_banner', $data['home']['sections'][0]['widget']);

        // Every section is `{widget, data}` — no other shape reaches the app.
        foreach ($data['home']['sections'] as $section) {
            $this->assertSame(['widget', 'data'], array_keys($section));
        }
    }

    public function test_org_carries_branding_the_selector_needs(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $org = $this->bootstrap()->assertOk()->json('data.org');

        $this->assertSame('t-namf', $org['id']);
        $this->assertSame('namf', $org['slug']);
        $this->assertSame('NAMF', $org['display_name']);
        $this->assertArrayHasKey('logo_url', $org);
        $this->assertArrayHasKey('brand_color', $org);
    }

    public function test_an_unassigned_tenant_gets_409(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->tenantWithLayout(null);

        $this->bootstrap()->assertStatus(409)->assertJsonPath('error.code', 'sdui_layout_unassigned');
    }

    public function test_the_version_gate_fails_closed(): void
    {
        $this->seed(AppSettingsSeeder::class);
        $this->seed(SduiFederationLayoutSeeder::class);
        $this->tenantWithLayout('federation');

        $this->bootstrap([])->assertStatus(400)->assertJsonPath('error.code', 'app_version_required');
    }
}
