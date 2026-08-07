<?php

namespace Tests\Feature\Api\V1\Remittance;

use App\Models\AppSetting;
use App\Services\Remittance\RemittanceSeeder;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases;
use Tests\TestCase;

/**
 * Read-only mobile API mirror of the public Remittance page.
 *
 * GET /api/v1/remittance — public, module-gated by `remittance`.
 */
class RemittanceApiTest extends TestCase
{
    use RefreshTwoDatabases;

    protected function setUp(): void
    {
        parent::setUp();

        // localhost is a central domain; skip the tenancy guards like the other
        // API feature tests (LegalApiTest etc.).
        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);

        $this->enableModule(true);
    }

    private function enableModule(bool $enabled): void
    {
        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.remittance'],
            ['value_bool' => $enabled, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();
    }

    public function test_returns_page_and_providers_with_correct_envelope(): void
    {
        (new RemittanceSeeder)->seed();

        $response = $this->getJson('/api/v1/remittance');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'page' => ['title', 'subtitle', 'address', 'description', 'note'],
                    'providers' => [
                        ['id', 'name', 'description', 'logo_url', 'badge_color', 'badge_short_name', 'website', 'sort_order'],
                    ],
                ],
                'meta',
                'error',
            ]);

        // 8 seeded demo providers, ordered by sort_order then id.
        $response->assertJsonCount(8, 'data.providers');

        $providers = $response->json('data.providers');

        // Envelope + type contract on the first provider.
        $first = $providers[0];
        $this->assertIsInt($first['id']);
        $this->assertIsString($first['name']);
        $this->assertIsString($first['description']);
        $this->assertNull($first['logo_url']); // seeded providers have no logo
        $this->assertIsString($first['badge_color']);
        $this->assertIsString($first['badge_short_name']);
        $this->assertIsInt($first['sort_order']);

        // Ordering: sort_order ascending.
        $sortOrders = array_column($providers, 'sort_order');
        $sorted = $sortOrders;
        sort($sorted);
        $this->assertSame($sorted, $sortOrders);

        // Page header resolved (default lang → English content present).
        $response->assertJsonPath('data.page.title', 'Remittance Services');
        $response->assertJsonPath('data.page.address', 'Mayadevi 6, Shivpur, Rupandehi');
    }

    public function test_english_locale_returns_english_provider_name(): void
    {
        (new RemittanceSeeder)->seed();

        $this->getJson('/api/v1/remittance?lang=en')
            ->assertOk()
            // First provider (sort_order 10) is IME Remit.
            ->assertJsonPath('data.providers.0.name', 'IME Remit')
            ->assertJsonPath('data.providers.0.badge_color', '#D32F2F')
            ->assertJsonPath('data.providers.0.badge_short_name', 'IME REMIT');
    }

    public function test_nepali_locale_returns_nepali_provider_name(): void
    {
        (new RemittanceSeeder)->seed();

        $this->getJson('/api/v1/remittance?lang=ne')
            ->assertOk()
            // Nepali name for the first provider.
            ->assertJsonPath('data.providers.0.name', 'आई. एम. ई. रेमिट (IME Remit)')
            // Description has no English variant seeded → Nepali falls through.
            ->assertJsonPath('data.page.title', 'रेमिट्यान्स सेवाहरू');
    }

    public function test_logo_url_is_null_when_no_logo_uploaded(): void
    {
        (new RemittanceSeeder)->seed();

        $providers = $this->getJson('/api/v1/remittance')->json('data.providers');

        foreach ($providers as $provider) {
            $this->assertNull($provider['logo_url']);
        }
    }

    public function test_returns_403_when_module_disabled(): void
    {
        $this->enableModule(false);

        // CheckModuleEnabled returns 403 for API/JSON requests.
        $this->getJson('/api/v1/remittance')->assertForbidden();
    }
}
