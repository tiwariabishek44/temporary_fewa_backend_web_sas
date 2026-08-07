<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Support\Permissions\PermissionHelper;
use App\Support\Seo\SitemapGenerator;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class GeneralSettingsForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public string $nameEn;

    public string $nameNe;

    public ?string $addressEn;

    public ?string $addressNe;

    public ?string $phonePrimary;

    public ?string $phoneSecondary;

    public ?string $email;

    public ?string $facebook;

    public ?string $instagram;

    public ?string $youtube;

    public ?string $xHandle;

    public ?string $tiktok;

    public int $establishedYear;

    public string $privacyUrl;

    public string $termsUrl;

    public bool $enablePush;

    public bool $enableSms;

    public bool $autoInvoiceOnRegistration;

    public bool $googleEnabled;

    public bool $phoneRequired;

    public bool $phoneVerificationRequired;

    public $chiefSecretarySignature;

    public $presidentSignature;

    public ?string $chiefSecretarySignaturePath = null;

    public ?string $presidentSignaturePath = null;

    public ?string $chiefSecretarySignaturePreview = null;

    public ?string $presidentSignaturePreview = null;

    public function mount(): void
    {
        $this->nameEn = Settings::get('org.name_en', '');
        $this->nameNe = Settings::get('org.name_ne', '');
        $this->addressEn = Settings::get('org.address_en');
        $this->addressNe = Settings::get('org.address_ne');
        $this->phonePrimary = Settings::get('org.phone_primary', Settings::get('org.phone'));
        $this->phoneSecondary = Settings::get('org.phone_secondary');
        $this->email = Settings::get('org.email');
        $this->facebook = Settings::get('org.social.facebook');
        $this->instagram = Settings::get('org.social.instagram');
        $this->youtube = Settings::get('org.social.youtube');
        $this->xHandle = Settings::get('org.social.x');
        $this->tiktok = Settings::get('org.social.tiktok');
        $this->establishedYear = (int) Settings::get('org.established_year', now()->year);
        $this->privacyUrl = Settings::get('legal.privacy_url', '#');
        $this->termsUrl = Settings::get('legal.terms_url', '#');
        $this->enablePush = (bool) Settings::get('features.enable_push', true);
        $this->enableSms = (bool) Settings::get('features.enable_sms', false);
        $this->autoInvoiceOnRegistration = (bool) Settings::get('renewal.auto_invoice_on_registration', false);
        $this->googleEnabled = Settings::getBool('registration.google_enabled', false);
        $this->phoneRequired = Settings::getBool('registration.phone_required', true);
        $this->phoneVerificationRequired = Settings::getBool('registration.phone_verification_required', false);

        $this->chiefSecretarySignaturePath = Settings::get('org.signature.chief_secretary_path');
        $this->presidentSignaturePath = Settings::get('org.signature.president_path');
        $this->chiefSecretarySignaturePreview = $this->signaturePreview($this->chiefSecretarySignaturePath);
        $this->presidentSignaturePreview = $this->signaturePreview($this->presidentSignaturePath);
    }

    public function save(): void
    {
        $validated = $this->validate([
            'nameEn' => ['required', 'string', 'max:120'],
            'nameNe' => ['required', 'string', 'max:120'],
            'addressEn' => ['nullable', 'string', 'max:255'],
            'addressNe' => ['nullable', 'string', 'max:255'],
            'phonePrimary' => ['nullable', 'string', 'max:30'],
            'phoneSecondary' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email'],
            'facebook' => ['nullable', 'url', 'max:255'],
            'instagram' => ['nullable', 'url', 'max:255'],
            'youtube' => ['nullable', 'url', 'max:255'],
            'xHandle' => ['nullable', 'url', 'max:255'],
            'tiktok' => ['nullable', 'url', 'max:255'],
            'establishedYear' => ['required', 'integer', 'between:1900,'.now()->year],
            'privacyUrl' => ['required', 'string', 'max:255'],
            'termsUrl' => ['required', 'string', 'max:255'],
            'enablePush' => ['boolean'],
            'enableSms' => ['boolean'],
            'autoInvoiceOnRegistration' => ['boolean'],
            'googleEnabled' => ['boolean'],
            'phoneRequired' => ['boolean'],
            'phoneVerificationRequired' => ['boolean'],
            'chiefSecretarySignature' => ['nullable', 'image', 'mimes:png,webp', 'max:1024'],
            'presidentSignature' => ['nullable', 'image', 'mimes:png,webp', 'max:1024'],
        ]);

        if ($validated['autoInvoiceOnRegistration']) {
            if (! PermissionHelper::adminCan(auth('admin')->user(), 'settings.manage')) {
                $this->addError('autoInvoiceOnRegistration', __('settings.general.errors.renewal_permission'));

                return;
            }

            $missingCharge = MembershipType::query()
                ->where('is_active', true)
                ->where(function ($query): void {
                    $query->whereNull('default_renewal_charge')
                        ->orWhere('default_renewal_charge', '<=', 0);
                })
                ->exists();

            if ($missingCharge) {
                $this->addError('autoInvoiceOnRegistration', __('settings.general.errors.missing_membership_charge'));

                return;
            }
        }

        foreach (['addressEn', 'addressNe', 'phonePrimary', 'phoneSecondary', 'email', 'facebook', 'instagram', 'youtube', 'xHandle', 'tiktok'] as $field) {
            if (array_key_exists($field, $validated) && $validated[$field] === '') {
                $validated[$field] = null;
            }
        }

        $this->persist('org.name_en', ['value_string' => $validated['nameEn']]);
        $this->persist('org.name_ne', ['value_string' => $validated['nameNe']]);
        $this->persist('org.address_en', ['value_string' => $validated['addressEn']]);
        $this->persist('org.address_ne', ['value_string' => $validated['addressNe']]);
        $this->persist('org.phone', ['value_string' => $validated['phonePrimary']]);
        $this->persist('org.phone_primary', ['value_string' => $validated['phonePrimary']]);
        $this->persist('org.phone_secondary', ['value_string' => $validated['phoneSecondary']]);
        $this->persist('org.email', ['value_string' => $validated['email']]);
        $this->persist('org.social.facebook', ['value_string' => $validated['facebook']]);
        $this->persist('org.social.instagram', ['value_string' => $validated['instagram']]);
        $this->persist('org.social.youtube', ['value_string' => $validated['youtube']]);
        $this->persist('org.social.x', ['value_string' => $validated['xHandle']]);
        $this->persist('org.social.tiktok', ['value_string' => $validated['tiktok']]);
        $this->persist('org.established_year', ['value_int' => $validated['establishedYear']]);
        $this->persist('legal.privacy_url', ['value_string' => $validated['privacyUrl']]);
        $this->persist('legal.terms_url', ['value_string' => $validated['termsUrl']]);
        $this->persist('features.enable_push', ['value_bool' => $validated['enablePush']]);
        $this->persist('features.enable_sms', ['value_bool' => $validated['enableSms']]);
        $this->persist('renewal.auto_invoice_on_registration', ['value_bool' => $validated['autoInvoiceOnRegistration']]);
        $this->persist('registration.google_enabled', ['value_bool' => $validated['googleEnabled']]);
        $this->persist('registration.phone_required', ['value_bool' => $validated['phoneRequired']]);
        $this->persist('registration.phone_verification_required', ['value_bool' => $validated['phoneVerificationRequired']]);

        if ($this->chiefSecretarySignature) {
            $newPath = $this->storeSignature($this->chiefSecretarySignature, 'chief-secretary');
            $this->persist('org.signature.chief_secretary_path', ['value_string' => $newPath]);
            $this->deleteSignature($this->chiefSecretarySignaturePath);
            $this->chiefSecretarySignaturePath = $newPath;
            $this->chiefSecretarySignaturePreview = $this->signaturePreview($newPath);
            $this->chiefSecretarySignature = null;
        }

        if ($this->presidentSignature) {
            $newPath = $this->storeSignature($this->presidentSignature, 'president');
            $this->persist('org.signature.president_path', ['value_string' => $newPath]);
            $this->deleteSignature($this->presidentSignaturePath);
            $this->presidentSignaturePath = $newPath;
            $this->presidentSignaturePreview = $this->signaturePreview($newPath);
            $this->presidentSignature = null;
        }

        Settings::flushCache();

        $this->toastSuccess(__('settings.general.saved'));
    }

    private function persist(string $key, array $values): void
    {
        AppSetting::updateValue($key, $values, auth('admin')->id());
    }

    private function storeSignature(UploadedFile $file, string $role): string
    {
        $filename = sprintf('%s-%s.%s', $role, now()->timestamp, $file->getClientOriginalExtension());

        return $file->storeAs('signatures', $filename, 'public');
    }

    private function deleteSignature(?string $path): void
    {
        if (! $path) {
            return;
        }

        Storage::disk('public')->delete($path);
    }

    private function signaturePreview(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        if (filter_var($path, FILTER_VALIDATE_URL)) {
            return $path;
        }

        return Storage::disk('public')->url($path);
    }

    public function generateSitemap(): void
    {
        try {
            if (SitemapGenerator::generate()) {
                $this->toastSuccess(__('settings.general.sitemap_generated'));
            } else {
                $this->toastError(__('settings.general.sitemap_failed'));
            }
        } catch (\Exception $e) {
            logger()->error('Sitemap generation failed: '.$e->getMessage());
            $this->toastError(__('settings.general.sitemap_failed'));
        }
    }

    public function getSitemapInfo(): array
    {
        return [
            'exists' => SitemapGenerator::exists(),
            'lastModified' => SitemapGenerator::lastModified(),
            'url' => asset('sitemap.xml'),
        ];
    }

    public function render(): View
    {
        $sitemapInfo = $this->getSitemapInfo();

        return view('livewire.admin.settings.general-settings-form', [
            'sitemapInfo' => $sitemapInfo,
        ])->layout('layouts.dashboard', [
            'title' => __('settings.general.title'),
        ]);
    }
}
