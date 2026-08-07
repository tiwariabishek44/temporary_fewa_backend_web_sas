<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Org-wide payment QR + bilingual bank / eSewa details.
 *
 * Stored as flat AppSetting rows (org-wide, not per membership-type and not
 * per PaymentMethodAccount). Read back via the Settings facade so both the web
 * payment screens and the mobile API (GET /api/v1/meta/config) can surface them.
 */
class PaymentSettingsForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    /** New upload (transient); persisted as a public URL string. */
    public $qrImage;

    public ?string $qrImagePath = null;

    public ?string $bankDetailsEn = null;

    public ?string $bankDetailsNe = null;

    public ?string $esewaDetailsEn = null;

    public ?string $esewaDetailsNe = null;

    public ?string $instructionsEn = null;

    public ?string $instructionsNe = null;

    public function mount(): void
    {
        $this->qrImagePath = Settings::get('payment.qr_image_path');
        $this->bankDetailsEn = Settings::get('payment.bank_details_en');
        $this->bankDetailsNe = Settings::get('payment.bank_details_ne');
        $this->esewaDetailsEn = Settings::get('payment.esewa_details_en');
        $this->esewaDetailsNe = Settings::get('payment.esewa_details_ne');
        $this->instructionsEn = Settings::get('payment.instructions_en');
        $this->instructionsNe = Settings::get('payment.instructions_ne');
    }

    public function save(): void
    {
        $validated = $this->validate([
            'qrImage' => ['nullable', 'image', 'max:4096'],
            'bankDetailsEn' => ['nullable', 'string', 'max:2000'],
            'bankDetailsNe' => ['nullable', 'string', 'max:2000'],
            'esewaDetailsEn' => ['nullable', 'string', 'max:2000'],
            'esewaDetailsNe' => ['nullable', 'string', 'max:2000'],
            'instructionsEn' => ['nullable', 'string', 'max:2000'],
            'instructionsNe' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($this->qrImage) {
            $this->qrImagePath = $this->storeQr($this->qrImage);
            $this->qrImage = null;
        }

        $adminId = auth('admin')->id();

        $this->persist('payment.qr_image_path', $this->qrImagePath, $adminId);
        $this->persist('payment.bank_details_en', $validated['bankDetailsEn'] ?? null, $adminId);
        $this->persist('payment.bank_details_ne', $validated['bankDetailsNe'] ?? null, $adminId);
        $this->persist('payment.esewa_details_en', $validated['esewaDetailsEn'] ?? null, $adminId);
        $this->persist('payment.esewa_details_ne', $validated['esewaDetailsNe'] ?? null, $adminId);
        $this->persist('payment.instructions_en', $validated['instructionsEn'] ?? null, $adminId);
        $this->persist('payment.instructions_ne', $validated['instructionsNe'] ?? null, $adminId);

        Settings::flushCache();

        $this->toastSuccess(__('settings.payment.saved'));
    }

    private function persist(string $key, ?string $value, ?int $adminId): void
    {
        AppSetting::updateValue($key, ['value_string' => $value], $adminId);
    }

    /**
     * Store the QR on the public disk and persist the RELATIVE path (not a
     * baked absolute URL). The public disk's URL host is rebound per request
     * (canonical / custom domain), so storing a URL would freeze the old host
     * into the DB and 404 after a domain switch — the URL is resolved on read
     * instead. (cf. reference_theme_logo_absolute_url_stale; mirrors
     * GeneralSettingsForm::storeQr.)
     */
    private function storeQr($file): string
    {
        return $file->storeAs('payment', 'qr-'.time().'.'.$file->getClientOriginalExtension(), 'public');
    }

    public function render(): View
    {
        return view('livewire.admin.settings.payment-settings-form')->layout('layouts.dashboard', [
            'title' => __('settings.payment.title'),
        ]);
    }
}
