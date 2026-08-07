<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Address;
use App\Models\AppSetting;
use App\Models\MembershipType;
use App\Support\Address\AddressConfig;
use App\Support\Address\CountryRepository;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class MembershipSettings extends Component
{
    use InteractsWithToasts;

    public bool $decoupledRegistration;

    public bool $allowReapply;

    public bool $requireDocuments;

    public bool $autoApprove;

    public bool $requireLocation;

    public bool $profileCompletionRequired;

    /**
     * PRE-EXISTING BUG, fixed here because it makes this component untestable:
     * a typed property with NO default is left UNINITIALIZED whenever its value
     * is null, because Livewire deliberately refuses to hydrate null into a typed
     * property (HandleComponents::hydrateProperties — "Typed properties shouldn't
     * be set back to 'null'. It will throw an error..."). save() then fatals on
     * first read. In a browser it is masked: the textarea always posts '' rather
     * than null. It is not masked for any code path that calls save() without the
     * input round-tripping — including every Livewire test of this screen.
     * `= null` costs nothing (mount() overwrites it) and removes the whole class.
     */
    public ?string $applicationTermsTextEn = null;

    public ?string $applicationTermsTextNe = null;

    /**
     * Address capture (App\Support\Address\AddressConfig). The master toggle is
     * OFF by default and these rows live in the tenant's own app_settings table,
     * which is what keeps the feature invisible to every tenant that does not
     * ask for it.
     */
    public bool $addressEnabled = false;

    public bool $addressPermanentEnabled = true;

    public bool $addressPermanentRequired = true;

    public ?string $addressPermanentDefaultCountry = null;

    /** @var array<int, int> Empty = every membership type. */
    public array $addressPermanentTypeIds = [];

    public bool $addressTemporaryEnabled = true;

    public bool $addressTemporaryRequired = false;

    public ?string $addressTemporaryDefaultCountry = null;

    /** @var array<int, int> Empty = every membership type. */
    public array $addressTemporaryTypeIds = [];

    public function mount(): void
    {
        $this->decoupledRegistration = Settings::getBool('membership.decoupled_registration', true);
        $this->allowReapply = Settings::getBool('membership.allow_reapply', true);
        $this->requireDocuments = Settings::getBool('membership.require_documents', true);
        $this->autoApprove = Settings::getBool('membership.auto_approve', false);
        $this->requireLocation = Settings::getBool('membership.require_location', false);
        $this->profileCompletionRequired = Settings::getBool('registration.profile_completion_required', true);
        $this->applicationTermsTextEn = Settings::get('membership.application_terms_text_en');
        $this->applicationTermsTextNe = Settings::get('membership.application_terms_text_ne');

        $config = app(AddressConfig::class);

        $this->addressEnabled = $config->enabled();
        $this->addressPermanentEnabled = (bool) Settings::getBool('membership.address.permanent.enabled', true);
        $this->addressPermanentRequired = (bool) Settings::getBool('membership.address.permanent.required', true);
        $this->addressPermanentDefaultCountry = $config->defaultCountry(Address::KIND_PERMANENT);
        $this->addressPermanentTypeIds = $config->membershipTypeIds(Address::KIND_PERMANENT);
        $this->addressTemporaryEnabled = (bool) Settings::getBool('membership.address.temporary.enabled', true);
        $this->addressTemporaryRequired = (bool) Settings::getBool('membership.address.temporary.required', false);
        $this->addressTemporaryDefaultCountry = $config->defaultCountry(Address::KIND_TEMPORARY);
        $this->addressTemporaryTypeIds = $config->membershipTypeIds(Address::KIND_TEMPORARY);
    }

    public function save(): void
    {
        // A blank <select> posts '' — store it as "no default country", not as a
        // two-character code that fails validation and can never be cleared.
        $this->addressPermanentDefaultCountry = $this->blankToNull($this->addressPermanentDefaultCountry);
        $this->addressTemporaryDefaultCountry = $this->blankToNull($this->addressTemporaryDefaultCountry);

        $this->validate([
            'decoupledRegistration' => ['boolean'],
            'allowReapply' => ['boolean'],
            'requireDocuments' => ['boolean'],
            'autoApprove' => ['boolean'],
            'requireLocation' => ['boolean'],
            'profileCompletionRequired' => ['boolean'],
            'applicationTermsTextEn' => ['nullable', 'string', 'max:5000'],
            'applicationTermsTextNe' => ['nullable', 'string', 'max:5000'],
            'addressEnabled' => ['boolean'],
            'addressPermanentEnabled' => ['boolean'],
            'addressPermanentRequired' => ['boolean'],
            'addressPermanentDefaultCountry' => ['nullable', 'string', 'size:2'],
            'addressPermanentTypeIds' => ['array'],
            'addressPermanentTypeIds.*' => ['integer', 'exists:membership_types,id'],
            'addressTemporaryEnabled' => ['boolean'],
            'addressTemporaryRequired' => ['boolean'],
            'addressTemporaryDefaultCountry' => ['nullable', 'string', 'size:2'],
            'addressTemporaryTypeIds' => ['array'],
            'addressTemporaryTypeIds.*' => ['integer', 'exists:membership_types,id'],
        ]);

        // Spec §6: the address block collects province → district → local level
        // itself, and the FK triple the district map reads is DERIVED from it.
        // Leaving `require_location` on would ask the member for their Nepal
        // location a second time, in a different part of the same form.
        $locationSilenced = false;
        if ($this->addressEnabled && $this->requireLocation) {
            $this->requireLocation = false;
            $locationSilenced = true;
        }

        $this->persist('membership.decoupled_registration', ['value_bool' => $this->decoupledRegistration]);
        $this->persist('membership.allow_reapply', ['value_bool' => $this->allowReapply]);
        $this->persist('membership.require_documents', ['value_bool' => $this->requireDocuments]);
        $this->persist('membership.auto_approve', ['value_bool' => $this->autoApprove]);
        $this->persist('membership.require_location', ['value_bool' => $this->requireLocation]);
        $this->persist('registration.profile_completion_required', ['value_bool' => $this->profileCompletionRequired]);
        $this->persist('membership.application_terms_text_en', ['value_string' => $this->applicationTermsTextEn]);
        $this->persist('membership.application_terms_text_ne', ['value_string' => $this->applicationTermsTextNe]);

        $this->persist('membership.address.enabled', ['value_bool' => $this->addressEnabled]);
        $this->persistKind(Address::KIND_PERMANENT, $this->addressPermanentEnabled, $this->addressPermanentRequired, $this->addressPermanentDefaultCountry, $this->addressPermanentTypeIds);
        $this->persistKind(Address::KIND_TEMPORARY, $this->addressTemporaryEnabled, $this->addressTemporaryRequired, $this->addressTemporaryDefaultCountry, $this->addressTemporaryTypeIds);

        Settings::flushCache();

        $this->toastSuccess(__('settings.membership.saved'));

        if ($locationSilenced) {
            $this->toastSuccess(__('settings.membership.help.address_require_location_off'));
        }
    }

    /** @param  array<int, int>  $membershipTypeIds */
    private function persistKind(string $kind, bool $enabled, bool $required, ?string $defaultCountry, array $membershipTypeIds): void
    {
        $this->persist("membership.address.{$kind}.enabled", ['value_bool' => $enabled]);
        $this->persist("membership.address.{$kind}.required", ['value_bool' => $required]);
        $this->persist("membership.address.{$kind}.default_country", ['value_string' => $defaultCountry]);
        $this->persist("membership.address.{$kind}.membership_type_ids", [
            'value_json' => array_values(array_map('intval', $membershipTypeIds)),
        ]);
    }

    private function blankToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : strtoupper($value);
    }

    private function persist(string $key, array $values): void
    {
        AppSetting::updateValue($key, $values, auth('admin')->id());
    }

    public function render(): View
    {
        return view('livewire.admin.settings.membership-settings', [
            'membershipTypes' => MembershipType::query()
                ->orderBy('name_en')
                ->get(['id', 'name_en', 'name_ne']),
            'countryOptions' => app(CountryRepository::class)->options(),
        ]);
    }
}
