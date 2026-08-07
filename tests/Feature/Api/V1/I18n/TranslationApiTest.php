<?php

namespace Tests\Feature\Api\V1\I18n;

use App\Http\Middleware\InitializeTenancyByNestedHost;
use App\Models\Tenant;
use App\Models\TenantTranslation;
use App\Models\Translation;
use App\Support\I18n\TranslationOverlay;
use App\Support\Settings\Settings;
use Database\Seeders\LanguageSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Mobile-app dynamic i18n API — GET /api/v1/i18n and /api/v1/i18n/{locale}.
 *
 * Runs in a manually-initialised TENANT context (so tenant-DB override rows are
 * read) with the host-based tenancy middleware bypassed. Isolated API test DBs:
 *
 *   DB_DATABASE=fewaoms_test_api_tenant DB_CENTRAL_DATABASE=fewaoms_test_api \
 *     php artisan test tests/Feature/Api/V1/I18n
 */
class TranslationApiTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Cache::flush();

        $this->tenant = $this->createTestTenant('i18napi');
        tenancy()->initialize($this->tenant);

        // Manual tenancy init persists only if the host-resolution middleware
        // does not re-run/end it. Bypass it (and the central-domain guard).
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByNestedHost::class,
        ]);

        TenantTranslation::query()->delete();
        Translation::query()->delete();

        config(['i18n.enabled' => false]);
        Settings::flushCache();
        TranslationOverlay::flush();
    }

    protected function tearDown(): void
    {
        TenantTranslation::query()->delete();

        if (tenancy()->initialized) {
            tenancy()->end();
        }

        parent::tearDown();
    }

    public function test_map_returns_file_values_with_flag_off(): void
    {
        // A master row that WOULD override common.save if the flag were on.
        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'OVERRIDDEN',
        ]);

        config(['i18n.enabled' => false]);
        Settings::flushCache();
        TranslationOverlay::flush();

        $response = $this->getJson('/api/v1/i18n/en')->assertOk();

        $response->assertJsonPath('data.locale', 'en')
            ->assertJsonPath('meta.dynamic', false);

        // translations is a FLAT map keyed "group.key" (a literal dotted key),
        // so index it directly rather than via nested dot navigation.
        $this->assertSame('Save', $response->json('data.translations')['common.save']);
    }

    public function test_master_and_tenant_overrides_appear_with_flag_on(): void
    {
        config(['i18n.enabled' => true]);
        Settings::flushCache();

        Translation::create([
            'scope' => Translation::SCOPE_MASTER,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Master Save',
        ]);
        TenantTranslation::create([
            'scope' => Translation::SCOPE_TENANT,
            'locale' => 'en', 'group' => 'common', 'key' => 'save', 'value' => 'Tenant Save',
        ]);
        TranslationOverlay::flush();

        $response = $this->getJson('/api/v1/i18n/en')
            ->assertOk()
            ->assertJsonPath('meta.dynamic', true);

        $this->assertSame('Tenant Save', $response->json('data.translations')['common.save']);
    }

    public function test_etag_present_and_if_none_match_returns_304(): void
    {
        $first = $this->getJson('/api/v1/i18n/en')->assertOk();
        $etag = $first->headers->get('ETag');

        $this->assertNotEmpty($etag, 'Response must carry a strong ETag.');

        $this->getJson('/api/v1/i18n/en', ['If-None-Match' => $etag])
            ->assertStatus(304);
    }

    public function test_bare_v_query_param_never_returns_304(): void
    {
        // The overlay version is a single global counter with no locale term, so
        // a bare `?v=` can never prove the client holds THIS locale's bundle. It
        // must fall through to a full 200 (only If-None-Match may 304).
        $version = TranslationOverlay::version();

        $this->getJson('/api/v1/i18n/en?v='.$version)
            ->assertOk()
            ->assertJsonPath('data.locale', 'en');
    }

    public function test_v_from_one_locale_does_not_304_a_different_locale(): void
    {
        // Regression: a client keeps only the global integer version from /en and
        // then switches to /ko. Echoing that version as ?v= must NOT yield a 304
        // with an empty body — the client would render raw untranslated keys.
        $this->seed(LanguageSeeder::class);
        config(['i18n.enabled' => true]);
        Settings::flushCache();

        // A distinctive Korean override so we can prove the ko map came back
        // (also bumps the version, mirroring a real edit).
        TranslationOverlay::set('ko', 'common', 'save', 'Korean Save');

        $en = $this->getJson('/api/v1/i18n/en')->assertOk();
        $version = $en->json('data.version');
        $this->assertNotEmpty($en->json('data.translations'), 'English map must have a body.');

        $ko = $this->getJson('/api/v1/i18n/ko?v='.$version)->assertOk();
        $ko->assertJsonPath('data.locale', 'ko');
        $this->assertSame('Korean Save', $ko->json('data.translations')['common.save']);
    }

    public function test_same_locale_repeat_at_same_version_still_returns_304(): void
    {
        // The whole point of the endpoint: a genuine repeat for the SAME locale at
        // the SAME version still short-circuits (via the locale-seeded ETag).
        $first = $this->getJson('/api/v1/i18n/en')->assertOk();
        $etag = $first->headers->get('ETag');

        $this->getJson('/api/v1/i18n/en', ['If-None-Match' => $etag])
            ->assertStatus(304);
    }

    public function test_version_bump_changes_etag_and_invalidates_cache(): void
    {
        config(['i18n.enabled' => true]);
        Settings::flushCache();
        TranslationOverlay::flush();

        $etag1 = $this->getJson('/api/v1/i18n/en')->assertOk()->headers->get('ETag');

        // A superadmin edit: set() writes the row AND bumps the version.
        TranslationOverlay::set('en', 'common', 'save', 'Bumped Save');

        $second = $this->getJson('/api/v1/i18n/en')->assertOk();
        $etag2 = $second->headers->get('ETag');

        $this->assertNotSame($etag1, $etag2, 'A version bump must change the ETag.');
        $this->assertSame('Bumped Save', $second->json('data.translations')['common.save']);

        // The stale ETag must NOT short-circuit anymore.
        $this->getJson('/api/v1/i18n/en', ['If-None-Match' => $etag1])
            ->assertOk();
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        $this->getJson('/api/v1/i18n/xx')
            ->assertStatus(404)
            ->assertJsonPath('error.code', 'locale_not_supported');
    }

    public function test_languages_index_returns_registry(): void
    {
        $this->seed(LanguageSeeder::class);

        config(['i18n.enabled' => true]);
        Settings::flushCache();

        $response = $this->getJson('/api/v1/i18n')->assertOk();

        $response->assertJsonPath('data.default_locale', 'en');

        $codes = collect($response->json('data.languages'))->pluck('code')->all();
        $this->assertContains('en', $codes);
        $this->assertContains('ne', $codes);
        $this->assertContains('ko', $codes);

        $languages = collect($response->json('data.languages'));
        $ne = $languages->firstWhere('code', 'ne');
        $this->assertSame('नेपाली', $ne['native_name']);
        $en = $languages->firstWhere('code', 'en');
        $this->assertTrue($en['is_default']);
    }
}
