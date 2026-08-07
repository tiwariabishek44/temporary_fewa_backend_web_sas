<?php

namespace Tests\Feature\PublicSite;

use App\Http\Controllers\Web\PublicNewsController;
use App\Mail\NotificationMail;
use App\Models\AppSetting;
use App\Models\CertificateTemplate;
use App\Models\Notification;
use App\Models\User;
use App\Services\Certificates\Renderer;
use App\Support\Settings\Settings;
use App\View\Components\Public\Footer;
use Database\Seeders\CertificateSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use ReflectionMethod;
use Stancl\Tenancy\Events\TenantCreated;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\Feature\Tenancy\CreatesTenant;
use Tests\TestCase;

/**
 * Regression guard for the shared-lang brand leak.
 *
 * The Liquor Association of Kathmandu was the founding client, and its name got
 * baked into the SHARED Nepali lang files. Every one of the 28 tenants renders
 * the same `lang/ne/*.php`, so all of them inherited it: Rolpali Sewa Samaj's
 * live footer read "© 2026 काठमाडौँ मदिरा संघ" and described itself as serving
 * licensed liquor businesses in Kathmandu — and `notices.admin.mail_footer`
 * shipped the same claim in outbound NOTIFICATION EMAIL.
 *
 * The fix: the shared strings interpolate `:name`, and every caller resolves it
 * through Settings::orgName(). These tests pin BOTH halves — the strings must
 * not name any specific org, and the callers must actually feed the tenant's
 * name in (a `:name` nobody populates renders the literal placeholder, which is
 * just a different bug).
 */
class TenantOrgNameBrandingTest extends TestCase
{
    use CreatesTenant;
    use RefreshDatabase;

    /** The founding client's brand, in the Devanagari that leaked. */
    private const FOUNDING_CLIENT_NE = 'मदिरा';

    private const TENANT_NAME_NE = 'रोल्पाली सेवा समाज';

    private const TENANT_NAME_EN = 'Rolpali Sewa Samaj';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([TenantCreated::class, TenantDeleted::class]);
        Settings::flushCache();
    }

    protected function tearDown(): void
    {
        if (tenancy()->initialized) {
            tenancy()->end();
        }

        Settings::flushCache();

        parent::tearDown();
    }

    /**
     * @param  array<string, string|null>  $names  org.name_* values; null = no row at all.
     */
    private function seedOrgNames(array $names): void
    {
        foreach ($names as $key => $value) {
            if ($value === null) {
                continue;
            }

            AppSetting::updateValue("org.{$key}", ['value_string' => $value]);
        }

        Settings::flushCache();
    }

    private function renderFooter(string $locale): string
    {
        app()->setLocale($locale);

        return (new Footer)->render()->render();
    }

    // -----------------------------------------------------------------------
    // The four leaked strings now carry THIS tenant's name
    // -----------------------------------------------------------------------

    public function test_nepali_footer_copyright_renders_the_tenant_name_not_the_founding_client(): void
    {
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => self::TENANT_NAME_NE]);

        $html = $this->renderFooter('ne');

        $this->assertStringContainsString(
            '© '.now()->year.' '.self::TENANT_NAME_NE,
            $html,
            'The Nepali footer copyright must name the tenant.'
        );
        $this->assertStringNotContainsString(self::FOUNDING_CLIENT_NE, $html);
    }

    public function test_english_footer_copyright_renders_the_tenant_name_not_the_saas_vendor(): void
    {
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => self::TENANT_NAME_NE]);

        $html = $this->renderFooter('en');

        $this->assertStringContainsString('© '.now()->year.' '.self::TENANT_NAME_EN, $html);
        // The old en string hardcoded the SaaS vendor's name — generic, but still
        // not the tenant's, so it was equally wrong on every tenant's footer.
        $this->assertStringNotContainsString('Fewa Organization Management System', $html);
    }

    public function test_nepali_footer_tagline_names_the_tenant_and_drops_the_liquor_copy(): void
    {
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => self::TENANT_NAME_NE]);

        $html = $this->renderFooter('ne');

        $this->assertStringContainsString(self::TENANT_NAME_NE, $html);
        // "…licensed liquor businesses in Kathmandu…" must be gone.
        $this->assertStringNotContainsString(self::FOUNDING_CLIENT_NE, $html);
        $this->assertStringNotContainsString('इजाजतपत्र प्राप्त', $html);
    }

    public function test_nepali_news_subheading_names_the_tenant(): void
    {
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => self::TENANT_NAME_NE]);
        app()->setLocale('ne');

        $view = app(PublicNewsController::class)(Request::create('/news', 'GET'));

        // The controller must actually supply the name the blade interpolates.
        $this->assertSame(self::TENANT_NAME_NE, $view->getData()['orgName']);

        $html = $view->render();

        $this->assertStringContainsString(self::TENANT_NAME_NE.' का ताजा समाचार', $html);
        $this->assertStringNotContainsString(self::FOUNDING_CLIENT_NE, $html);
    }

    // -----------------------------------------------------------------------
    // The email path — this one leaves the building
    // -----------------------------------------------------------------------

    public function test_notification_email_footer_names_the_tenant_in_the_recipients_locale(): void
    {
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => self::TENANT_NAME_NE]);

        $user = User::factory()->create(['preferred_locale' => 'ne']);
        $notification = Notification::factory()->create(['user_id' => $user->id]);

        $html = (new NotificationMail($notification, $user))->render();

        $this->assertStringContainsString(
            'तपाईंको खाता '.self::TENANT_NAME_NE.' मा दर्ता भएकाले',
            $html,
            'The Nepali mail footer must name the recipient\'s own organization.'
        );
        $this->assertStringNotContainsString(self::FOUNDING_CLIENT_NE, $html);
    }

    public function test_notification_email_footer_uses_english_name_for_an_english_recipient(): void
    {
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => self::TENANT_NAME_NE]);

        $user = User::factory()->create(['preferred_locale' => 'en']);
        $notification = Notification::factory()->create(['user_id' => $user->id]);

        $html = (new NotificationMail($notification, $user))->render();

        $this->assertStringContainsString(
            'your account is registered with '.self::TENANT_NAME_EN,
            $html
        );
    }

    // -----------------------------------------------------------------------
    // Fallback chain — it must NEVER render blank or a literal ":name"
    // -----------------------------------------------------------------------

    public function test_missing_nepali_name_falls_back_to_the_english_name(): void
    {
        // A tenant that never set a Nepali org name: no org.name_ne row at all.
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN]);

        $this->assertSame(self::TENANT_NAME_EN, Settings::orgName('ne'));

        // The regression this pins: Settings::get() would substitute the config
        // default here, and config/settings.php sets defaults.org.name_ne to the
        // SaaS VENDOR's Nepali name. Resolving through get() would therefore put
        // the VENDOR's name on the Nepali footer of a tenant that had set only an
        // English name — the same "wrong org on the page" bug as the LAK leak,
        // with a different name in it. The tenant's own name must win.
        $this->assertNotSame('फेवा संगठन व्यवस्थापन प्रणाली', Settings::orgName('ne'));

        $html = $this->renderFooter('ne');

        $this->assertStringContainsString('© '.now()->year.' '.self::TENANT_NAME_EN, $html);
        $this->assertStringNotContainsString(':name', $html);
    }

    public function test_blank_nepali_name_row_falls_back_to_the_english_name(): void
    {
        // The nastier case: a row EXISTS but is empty. Settings::get() returns
        // the stored '' (the key exists), short-circuiting the config default —
        // this is the path that would render ":name" against an empty string.
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => '']);

        $this->assertSame(self::TENANT_NAME_EN, Settings::orgName('ne'));

        $html = $this->renderFooter('ne');

        $this->assertStringContainsString(self::TENANT_NAME_EN, $html);
        $this->assertStringNotContainsString(':name', $html);
        $this->assertStringNotContainsString('©  ', $html, 'Copyright must not render an empty name.');
    }

    public function test_a_tenant_with_no_org_names_at_all_falls_back_to_its_own_row_name(): void
    {
        // NOTE: no settings are written here, deliberately. An empty app_settings
        // IS this rung's precondition — and writing rows inside tenant context is
        // actively harmful: tenancy()->initialize() reconnects the tenant
        // connection and drops RefreshDatabase's transaction, so such writes
        // commit for real and leak into later tests (and later test classes).
        $tenant = $this->createTestTenant('gothpada');

        try {
            tenancy()->initialize($tenant);
            Settings::flushCache();

            // tenants.name is NOT NULL centrally, so it is always a usable name —
            // and it beats the vendor's config default, which is NOT this tenant.
            $this->assertSame($tenant->name, Settings::orgName('ne'));
            $this->assertNotSame('', trim(Settings::orgName('ne')));
            $this->assertNotSame('फेवा संगठन व्यवस्थापन प्रणाली', Settings::orgName('ne'));
        } finally {
            tenancy()->end();
        }
    }

    public function test_central_context_with_no_org_names_uses_the_vendor_default(): void
    {
        // No tenant to name — the vendor's own default is the right answer here,
        // and it is the ONLY context that can reach it.
        $this->assertFalse(tenancy()->initialized);

        $this->assertSame('फेवा संगठन व्यवस्थापन प्रणाली', Settings::orgName('ne'));
        $this->assertSame('Fewa Organization Management System', Settings::orgName('en'));
    }

    public function test_neutral_noun_is_the_final_rung_when_even_the_defaults_are_empty(): void
    {
        $this->seedOrgNames(['name_en' => '', 'name_ne' => '']);
        config(['settings.defaults.org.name_en' => '', 'settings.defaults.org.name_ne' => '']);

        $this->assertFalse(tenancy()->initialized);

        // Last rung: never empty, never a raw placeholder.
        $this->assertSame('संस्था', Settings::orgName('ne'));
        $this->assertSame('the organization', Settings::orgName('en'));

        $html = $this->renderFooter('ne');

        $this->assertStringContainsString('© '.now()->year.' संस्था', $html);
        $this->assertStringNotContainsString(':name', $html);
    }

    public function test_org_name_is_never_empty_even_with_every_source_blank(): void
    {
        // Strip every rung: blank rows, blank config defaults, no tenant. Also
        // probe a locale with no lang directory at all ('ko').
        $this->seedOrgNames(['name_en' => '', 'name_ne' => '']);
        config(['settings.defaults.org.name_en' => '', 'settings.defaults.org.name_ne' => '']);

        foreach (['en', 'ne', 'ko'] as $locale) {
            $name = Settings::orgName($locale);

            $this->assertNotSame('', trim($name), "orgName('{$locale}') must never be empty.");
            $this->assertStringNotContainsString(':name', $name);
        }
    }

    // -----------------------------------------------------------------------
    // The "never again" guard: no shared lang file may name a specific client
    // -----------------------------------------------------------------------

    public function test_no_shared_lang_file_hardcodes_a_client_brand(): void
    {
        // Latin AND Devanagari. A shared lang file is rendered by all 28
        // tenants, so ANY specific org name in one is a leak by construction.
        $brands = [
            'मदिरा',            // "liquor" — the founding client's name
            'काठमाडौँ मदिरा',   // "Kathmandu Liquor …"
            'Liquor Association',
            'सानाकिसान',
            'जनउत्थान',
            'रोल्पाली',
            'Sana Kisan',
            'Rolpali',
            'Janautthan',
            'Gothpada',
        ];

        $files = [];
        foreach (glob(lang_path('*'), GLOB_ONLYDIR) as $dir) {
            $files = array_merge($files, glob($dir.'/*.php'));
        }
        $files = array_merge($files, glob(lang_path('*.json')));

        $this->assertNotEmpty($files, 'Sanity: the lang sweep must actually find files.');

        $offenders = [];
        foreach ($files as $file) {
            // Scan the TRANSLATIONS, not the file text. Reading raw bytes cannot
            // tell a shipped string from a `//` comment that merely mentions a
            // client, so it flagged harmless documentation and would break every
            // future PR whose comment says "Rolpali". Loading the file yields
            // exactly what Laravel would hand to trans() — comments are gone by
            // construction, because PHP has already discarded them.
            $translations = str_ends_with($file, '.json')
                ? json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR)
                : require $file;

            $this->assertIsArray($translations, "Sanity: {$file} must load as an array of translations.");

            foreach ($this->flattenTranslations($translations) as $path => $value) {
                foreach ($brands as $brand) {
                    if (str_contains($value, $brand)) {
                        $offenders[] = basename(dirname($file)).'/'.basename($file).' → '.$path.' → '.$brand;
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            "Shared lang files must not hardcode a client's name — use :name + Settings::orgName().\n".
            "Offenders:\n".implode("\n", $offenders)
        );
    }

    /**
     * Flatten a loaded lang array to `dot.path => scannable text` leaves.
     *
     * KEYS are scanned as well as values, deliberately. In a `.json` lang file the
     * key IS the source string — Laravel echoes it verbatim when the translation is
     * missing, so a brand in a key ships to the screen just as surely as one in a
     * value. PHP lang keys are developer-facing identifiers that never render, but
     * a `rolpali_notice` key is a leak-shaped smell worth failing on, and including
     * them costs nothing. Non-string leaves (ints/bools/null) can't carry a brand
     * and are cast away.
     *
     * @param  array<array-key, mixed>  $translations
     * @return array<string, string>
     */
    private function flattenTranslations(array $translations, string $prefix = ''): array
    {
        $flat = [];

        foreach ($translations as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

            // The key itself is scannable text, whatever the value turns out to be.
            $flat[$path.' (key)'] = (string) $key;

            if (is_array($value)) {
                $flat = array_merge($flat, $this->flattenTranslations($value, $path));

                continue;
            }

            if (is_string($value)) {
                $flat[$path] = $value;
            }
        }

        return $flat;
    }

    // -----------------------------------------------------------------------
    // Same bug class, different surface: the SEEDED certificate template
    // -----------------------------------------------------------------------

    /**
     * CertificateSeeder runs for every tenant DB (tenancy.seeder_parameters →
     * DatabaseSeeder → CertificateSeeder), and Certificates\Renderer prints
     * `zones.left.title_ne` / `zones.center.heading_*` straight onto the issued
     * certificate. The seeder used to bake the founding client's brand into
     * left.title_ne, so every tenant's membership certificate named a stranger.
     */
    public function test_certificate_seeder_stamps_no_org_name_into_every_tenant_template(): void
    {
        $this->seed(CertificateSeeder::class);

        $template = CertificateTemplate::query()->where('slug', 'membership-certificate')->firstOrFail();

        $zones = $template->header_config['zones'] ?? [];

        // The identity slots must ship EMPTY — the renderer resolves them per tenant.
        $this->assertSame('', (string) data_get($zones, 'left.title_ne'));
        $this->assertSame('', (string) data_get($zones, 'center.heading_ne'));
        $this->assertSame('', (string) data_get($zones, 'center.heading_en'));
        $this->assertSame('', (string) data_get($zones, 'center.tagline_ne'));

        $encoded = json_encode($template->header_config, JSON_UNESCAPED_UNICODE);

        $this->assertStringNotContainsString(self::FOUNDING_CLIENT_NE, $encoded);
        $this->assertStringNotContainsString('शाखा काठमाडौं', $encoded, '"Kathmandu Branch" is the founding client\'s, not every tenant\'s.');
        $this->assertStringNotContainsString('Fewa Organization Management System', $encoded, 'The certificate must name the TENANT, not the SaaS vendor.');
    }

    public function test_certificate_header_falls_back_to_the_tenant_org_name(): void
    {
        $this->seed(CertificateSeeder::class);
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => self::TENANT_NAME_NE]);

        $template = CertificateTemplate::query()->where('slug', 'membership-certificate')->firstOrFail();

        // buildHeaderContext is a private pure mapping — reflect rather than stand
        // up the whole ImageMagick/rsvg render pipeline just to read four strings.
        $renderer = app(Renderer::class);
        $method = new ReflectionMethod($renderer, 'buildHeaderContext');
        $header = $method->invoke($renderer, $template);

        $this->assertSame(self::TENANT_NAME_NE, $header['center']['heading_ne']);
        $this->assertSame(self::TENANT_NAME_EN, $header['center']['heading_en']);
        $this->assertStringNotContainsString(self::FOUNDING_CLIENT_NE, json_encode($header, JSON_UNESCAPED_UNICODE));
    }

    /**
     * An explicitly-set header must still win — the fallback fires only when the
     * slot is blank, so a tenant that customized its certificate keeps its text.
     */
    public function test_certificate_header_keeps_an_explicit_tenant_supplied_heading(): void
    {
        $this->seed(CertificateSeeder::class);
        $this->seedOrgNames(['name_en' => self::TENANT_NAME_EN, 'name_ne' => self::TENANT_NAME_NE]);

        $template = CertificateTemplate::query()->where('slug', 'membership-certificate')->firstOrFail();
        $template->header_config = [
            'zones' => [
                'center' => ['heading_ne' => 'कुनै अर्को नाम', 'heading_en' => 'Some Other Name'],
            ],
        ];

        $renderer = app(Renderer::class);
        $method = new ReflectionMethod($renderer, 'buildHeaderContext');
        $header = $method->invoke($renderer, $template);

        $this->assertSame('कुनै अर्को नाम', $header['center']['heading_ne']);
        $this->assertSame('Some Other Name', $header['center']['heading_en']);
    }
}
