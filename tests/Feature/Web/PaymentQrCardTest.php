<?php

namespace Tests\Feature\Web;

use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Org-wide "Scan to pay" card (x-public.payment-qr-card).
 *
 * The same card is embedded in the registration wizard payment step and the
 * user invoice view. It must:
 *   - resolve the QR's RELATIVE stored path to a URL at READ time (never bake
 *     an absolute URL into the DB — see reference_theme_logo_absolute_url_stale),
 *   - render the QR image + bilingual details when any payment.* setting is set,
 *   - localize to the current app locale,
 *   - render NOTHING when every payment.* setting is empty (no empty card).
 */
class PaymentQrCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Settings::flushCache();
    }

    private function renderCard(): string
    {
        return Blade::render('<x-public.payment-qr-card />');
    }

    public function test_renders_qr_and_details_when_set(): void
    {
        Storage::fake('public');

        // QR stored as a RELATIVE disk path (how PaymentSettingsForm persists it).
        AppSetting::updateValue('payment.qr_image_path', ['value_string' => 'payment/qr-1.png']);
        AppSetting::updateValue('payment.bank_details_en', ['value_string' => 'Bank line ENGLISH']);
        AppSetting::updateValue('payment.esewa_details_en', ['value_string' => 'eSewa ENGLISH']);
        AppSetting::updateValue('payment.instructions_en', ['value_string' => 'Instruction ENGLISH']);
        Settings::flushCache();

        app()->setLocale('en');
        $html = $this->renderCard();

        // The card resolves the relative path to a URL at read time.
        $expectedUrl = Storage::disk('public')->url('payment/qr-1.png');
        $this->assertStringContainsString($expectedUrl, $html);
        $this->assertStringContainsString('Bank line ENGLISH', $html);
        $this->assertStringContainsString('eSewa ENGLISH', $html);
        $this->assertStringContainsString('Instruction ENGLISH', $html);
    }

    public function test_resolves_relative_qr_path_to_url_at_read_time(): void
    {
        Storage::fake('public');

        AppSetting::updateValue('payment.qr_image_path', ['value_string' => 'payment/qr-77.png']);
        Settings::flushCache();

        $html = $this->renderCard();

        // The bare path must NOT appear as the src; the resolved URL must.
        $expectedUrl = Storage::disk('public')->url('payment/qr-77.png');
        $this->assertStringContainsString('src="'.e($expectedUrl).'"', $html);
        $this->assertStringContainsString('payment/qr-77.png', $expectedUrl); // sanity
    }

    public function test_passes_through_legacy_absolute_qr_url(): void
    {
        // Back-compat: rows persisted before the relative-path fix hold an
        // absolute URL — render it as-is rather than double-prefixing.
        $absolute = 'https://tenant.test/storage/payment/legacy-qr.png';
        AppSetting::updateValue('payment.qr_image_path', ['value_string' => $absolute]);
        Settings::flushCache();

        $html = $this->renderCard();

        $this->assertStringContainsString('src="'.e($absolute).'"', $html);
    }

    public function test_localizes_to_nepali(): void
    {
        AppSetting::updateValue('payment.bank_details_en', ['value_string' => 'Bank EN only']);
        AppSetting::updateValue('payment.bank_details_ne', ['value_string' => 'बैंक नेपाली']);
        Settings::flushCache();

        app()->setLocale('ne');
        $html = $this->renderCard();

        $this->assertStringContainsString('बैंक नेपाली', $html);
        $this->assertStringNotContainsString('Bank EN only', $html);
    }

    public function test_falls_back_to_english_when_nepali_empty(): void
    {
        AppSetting::updateValue('payment.bank_details_en', ['value_string' => 'Only English bank']);
        Settings::flushCache();

        app()->setLocale('ne');
        $html = $this->renderCard();

        $this->assertStringContainsString('Only English bank', $html);
    }

    public function test_renders_nothing_when_all_empty(): void
    {
        AppSetting::query()->where('key', 'like', 'payment.%')->delete();
        Settings::flushCache();

        $html = trim($this->renderCard());

        $this->assertSame('', $html, 'Expected no card markup when all payment.* settings are empty.');
    }

    public function test_qr_only_still_renders(): void
    {
        Storage::fake('public');

        AppSetting::updateValue('payment.qr_image_path', ['value_string' => 'payment/only-qr.png']);
        Settings::flushCache();

        $html = $this->renderCard();

        $this->assertStringContainsString('only-qr.png', $html);
    }

    public function test_qr_is_clickable_and_downloadable_when_set(): void
    {
        Storage::fake('public');

        AppSetting::updateValue('payment.qr_image_path', ['value_string' => 'payment/qr-dl.png']);
        Settings::flushCache();

        app()->setLocale('en');
        $html = $this->renderCard();

        $expectedUrl = e(Storage::disk('public')->url('payment/qr-dl.png'));

        // Clickable: the QR is wrapped in an anchor that opens it full-size in a new tab.
        $this->assertMatchesRegularExpression(
            '/<a[^>]+href="'.preg_quote($expectedUrl, '/').'"[^>]*target="_blank"/',
            $html,
            'Expected the QR to be wrapped in a new-tab link to the full-size image.'
        );

        // Download: a plain <a ... download> button (Alpine/JS-free).
        $this->assertMatchesRegularExpression(
            '/<a[^>]+href="'.preg_quote($expectedUrl, '/').'"[^>]*download="payment-qr\.png"/',
            $html,
            'Expected a download anchor for the QR image.'
        );
        $this->assertStringContainsString(__('payments.org_qr.download'), $html);
    }

    public function test_no_download_button_when_qr_absent(): void
    {
        // Text-only card: no QR ⇒ no clickable image and no orphan download button.
        AppSetting::updateValue('payment.bank_details_en', ['value_string' => 'Bank only, no QR']);
        Settings::flushCache();

        $html = $this->renderCard();

        $this->assertStringContainsString('Bank only, no QR', $html);
        $this->assertStringNotContainsString('download="payment-qr.png"', $html);
    }
}
