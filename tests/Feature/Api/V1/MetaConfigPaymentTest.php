<?php

namespace Tests\Feature\Api\V1;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/v1/meta/config — payment block.
 *
 * The mobile apps read this to render the "Scan to pay" screen, so the shape
 * must be stable: a top-level `payment` object with qr_image_url + bilingual
 * bank / eSewa / instruction fields, all null when unset.
 */
class MetaConfigPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Settings::flushCache();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
        ]);
    }

    public function test_meta_config_includes_payment_block(): void
    {
        $this->getJson('/api/v1/meta/config')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'payment' => [
                        'qr_image_url',
                        'bank_details_en',
                        'bank_details_ne',
                        'esewa_details_en',
                        'esewa_details_ne',
                        'instructions_en',
                        'instructions_ne',
                    ],
                ],
            ]);
    }

    public function test_payment_block_all_null_when_unset(): void
    {
        AppSetting::query()->where('key', 'like', 'payment.%')->delete();
        Settings::flushCache();

        $this->getJson('/api/v1/meta/config')
            ->assertOk()
            ->assertJsonPath('data.payment.qr_image_url', null)
            ->assertJsonPath('data.payment.bank_details_en', null)
            ->assertJsonPath('data.payment.bank_details_ne', null)
            ->assertJsonPath('data.payment.esewa_details_en', null)
            ->assertJsonPath('data.payment.esewa_details_ne', null)
            ->assertJsonPath('data.payment.instructions_en', null)
            ->assertJsonPath('data.payment.instructions_ne', null);
    }

    public function test_payment_block_reflects_stored_values(): void
    {
        AppSetting::updateValue('payment.bank_details_en', ['value_string' => 'Bank line EN']);
        AppSetting::updateValue('payment.bank_details_ne', ['value_string' => 'Bank line NE']);
        AppSetting::updateValue('payment.esewa_details_en', ['value_string' => 'eSewa EN']);
        AppSetting::updateValue('payment.esewa_details_ne', ['value_string' => 'eSewa NE']);
        AppSetting::updateValue('payment.instructions_en', ['value_string' => 'How to pay EN']);
        AppSetting::updateValue('payment.instructions_ne', ['value_string' => 'How to pay NE']);
        Settings::flushCache();

        $this->getJson('/api/v1/meta/config')
            ->assertOk()
            ->assertJsonPath('data.payment.bank_details_en', 'Bank line EN')
            ->assertJsonPath('data.payment.bank_details_ne', 'Bank line NE')
            ->assertJsonPath('data.payment.esewa_details_en', 'eSewa EN')
            ->assertJsonPath('data.payment.esewa_details_ne', 'eSewa NE')
            ->assertJsonPath('data.payment.instructions_en', 'How to pay EN')
            ->assertJsonPath('data.payment.instructions_ne', 'How to pay NE');
    }

    public function test_qr_image_url_absolute_when_stored_as_relative_path(): void
    {
        // Stored as a relative storage path → resolved to an absolute URL.
        AppSetting::updateValue('payment.qr_image_path', ['value_string' => 'payment/qr-123.png']);
        Settings::flushCache();

        $url = $this->getJson('/api/v1/meta/config')
            ->assertOk()
            ->json('data.payment.qr_image_url');

        $this->assertNotNull($url);
        $this->assertNotFalse(filter_var($url, FILTER_VALIDATE_URL), "Expected absolute URL, got: {$url}");
        $this->assertStringContainsString('payment/qr-123.png', $url);
    }

    public function test_qr_image_url_passes_through_absolute_url(): void
    {
        // Already an absolute URL (how PaymentSettingsForm stores it) → unchanged.
        $absolute = 'https://tenant.fewaoms.com/storage/payment/qr-9.png';
        AppSetting::updateValue('payment.qr_image_path', ['value_string' => $absolute]);
        Settings::flushCache();

        $this->getJson('/api/v1/meta/config')
            ->assertOk()
            ->assertJsonPath('data.payment.qr_image_url', $absolute);
    }
}
