<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Settings\PaymentSettingsForm;
use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\Permission;
use App\Support\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * Payment QR + payment details settings form.
 *
 * Verifies:
 *   1. Saving persists all payment.* keys via AppSetting.
 *   2. Settings::get() returns the saved values (cache flushed after write).
 *   3. An uploaded QR image is stored to the public disk and its URL persisted.
 *   4. The form mounts with stored values.
 */
class PaymentSettingsFormTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Settings::flushCache();
        $this->actingAsAdmin();
    }

    public function test_save_persists_all_payment_detail_keys(): void
    {
        Livewire::test(PaymentSettingsForm::class)
            ->set('bankDetailsEn', 'Bank: NIC Asia | A/C: 123456')
            ->set('bankDetailsNe', 'बैंक: एनआईसी एसिया | खाता: १२३४५६')
            ->set('esewaDetailsEn', 'eSewa ID: 9800000000')
            ->set('esewaDetailsNe', 'इसेवा आईडी: ९८०००००००')
            ->set('instructionsEn', 'Scan and upload the slip.')
            ->set('instructionsNe', 'स्क्यान गरी स्लिप अपलोड गर्नुहोस्।')
            ->call('save')
            ->assertHasNoErrors();

        Settings::flushCache();

        $this->assertSame('Bank: NIC Asia | A/C: 123456', Settings::get('payment.bank_details_en'));
        $this->assertSame('बैंक: एनआईसी एसिया | खाता: १२३४५६', Settings::get('payment.bank_details_ne'));
        $this->assertSame('eSewa ID: 9800000000', Settings::get('payment.esewa_details_en'));
        $this->assertSame('इसेवा आईडी: ९८०००००००', Settings::get('payment.esewa_details_ne'));
        $this->assertSame('Scan and upload the slip.', Settings::get('payment.instructions_en'));
        $this->assertSame('स्क्यान गरी स्लिप अपलोड गर्नुहोस्।', Settings::get('payment.instructions_ne'));

        // Each key persisted into its own AppSetting row.
        $this->assertDatabaseHas('app_settings', ['key' => 'payment.bank_details_en']);
        $this->assertDatabaseHas('app_settings', ['key' => 'payment.esewa_details_en']);
    }

    public function test_save_stores_uploaded_qr_as_relative_path_not_absolute_url(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('qr.png', 300, 300);

        Livewire::test(PaymentSettingsForm::class)
            ->set('qrImage', $file)
            ->call('save')
            ->assertHasNoErrors();

        Settings::flushCache();

        $stored = Settings::get('payment.qr_image_path');
        $this->assertNotNull($stored);

        // Must be a RELATIVE disk path, NOT a baked absolute URL — the public
        // disk URL is rebound per request host (canonical / custom domain), so
        // a baked URL would 404 after a domain switch.
        // (cf. reference_theme_logo_absolute_url_stale)
        $this->assertStringStartsWith('payment/', $stored);
        $this->assertFalse(
            (bool) filter_var($stored, FILTER_VALIDATE_URL),
            "QR path must be relative, got an absolute URL: {$stored}"
        );

        // The stored file actually exists on the public disk at that path.
        $this->assertTrue(Storage::disk('public')->exists($stored));
    }

    public function test_form_mounts_with_stored_values(): void
    {
        AppSetting::updateValue('payment.bank_details_en', ['value_string' => 'Stored bank line']);
        // Stored as a relative disk path; the admin preview resolves it to a URL.
        AppSetting::updateValue('payment.qr_image_path', ['value_string' => 'payment/qr-1.png']);
        Settings::flushCache();

        Livewire::test(PaymentSettingsForm::class)
            ->assertSet('bankDetailsEn', 'Stored bank line')
            ->assertSet('qrImagePath', 'payment/qr-1.png');
    }

    public function test_rejects_non_image_qr_upload(): void
    {
        $file = UploadedFile::fake()->create('not-an-image.pdf', 100, 'application/pdf');

        Livewire::test(PaymentSettingsForm::class)
            ->set('qrImage', $file)
            ->call('save')
            ->assertHasErrors(['qrImage']);
    }

    private function actingAsAdmin(): AdminUser
    {
        $admin = AdminUser::factory()->create();

        $permission = Permission::query()->firstOrCreate(
            ['name' => 'settings.manage'],
            [
                'display_name' => 'Manage Settings',
                'group' => 'settings',
            ],
        );

        $admin->permissions()->syncWithoutDetaching([$permission->id]);

        session()->start();
        $this->actingAs($admin, 'admin');

        return $admin;
    }
}
