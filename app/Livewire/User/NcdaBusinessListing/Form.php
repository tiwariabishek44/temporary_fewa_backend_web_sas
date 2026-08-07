<?php

namespace App\Livewire\User\NcdaBusinessListing;

use App\Models\AppSetting;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Services\NcdaBusinessDirectory\ListingService;
use App\Support\NcdaBusinessDirectory\RegistrationEligibilityResolver;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Member self-service form for the single NCDA business directory listing
 * each member is permitted to own.
 *
 * Fork of App\Livewire\User\BusinessListing\Form.
 *
 * The page is rendered at `GET /you/my-directory-listing` (singular,
 * matching the `unique(user_id)` constraint on `ncda_business_listings`).
 *
 * State-aware behaviour:
 *  - No listing yet      → empty-state submission flow → `submit()` creates pending.
 *  - status=pending      → editable (policy::update); save still routes through `update()`.
 *  - status=active       → editable (auto-publishing edit); audit `member_edited`.
 *  - status=rejected     → editable; submit calls `resubmit()` and flips to pending.
 *  - status=unlisted     → readonly, cannot be edited by the member; admin must relist.
 *
 * Validation reflects the tenant settings persisted to
 * `app_settings.ncda_business_directory.value_json` (`gps_enabled`,
 * `location_required_depth`).
 */
class Form extends Component
{
    use WithFileUploads;

    public ?NcdaBusinessListing $listing = null;

    public string $business_name = '';

    public string $phone_primary = '';

    public ?int $category_id = null;

    public ?int $province_id = null;

    public ?int $district_id = null;

    public ?int $local_level_id = null;

    public ?string $gps_lat = null;

    public ?string $gps_lng = null;

    /** @var array<int, mixed> values keyed by field_definition.id */
    public array $fieldValues = [];

    /** @var array<int, mixed> uploads keyed by field_definition.id */
    public array $fieldImages = [];

    /** Fixed banner (cover) upload — Livewire TemporaryUploadedFile or null. */
    public $banner_image = null;

    /** Fixed profile/logo upload — Livewire TemporaryUploadedFile or null. */
    public $profile_image = null;

    public bool $readonly = false;

    public bool $registrationBlocked = false;

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user, 401);

        $this->listing = NcdaBusinessListing::query()
            ->where('user_id', $user->id)
            ->first();

        if ($this->listing) {
            $this->business_name = (string) $this->listing->business_name;
            $this->phone_primary = (string) $this->listing->phone_primary;
            $this->category_id = $this->listing->category_id;
            $this->province_id = $this->listing->province_id;
            $this->district_id = $this->listing->district_id;
            $this->local_level_id = $this->listing->local_level_id;
            $this->gps_lat = $this->listing->gps_lat !== null ? (string) $this->listing->gps_lat : null;
            $this->gps_lng = $this->listing->gps_lng !== null ? (string) $this->listing->gps_lng : null;

            foreach ($this->listing->fieldValues as $fv) {
                $this->fieldValues[$fv->field_definition_id] = $fv->value_text ?? $fv->value_number;
            }

            $this->readonly = $this->listing->isUnlisted();
        }

        if ($this->listing === null && ! RegistrationEligibilityResolver::userCanRegister($user)) {
            $this->registrationBlocked = true;
        }

        // Prefill the existing required `owner_name` EAV field from the
        // account name when it has no value yet, so members do not retype it.
        // It stays editable (a normal text field) — we only seed the default.
        $this->prefillOwnerName($user->name);
    }

    /**
     * Seed the `owner_name` custom field with the user's account name when the
     * member has not entered one. Reuses the existing required EAV field
     * (keyed `owner_name`) rather than introducing a column.
     */
    private function prefillOwnerName(?string $name): void
    {
        if ($name === null || trim($name) === '') {
            return;
        }

        $ownerNameId = NcdaBusinessListingFieldDefinition::query()
            ->where('key', 'owner_name')
            ->value('id');

        if ($ownerNameId === null) {
            return;
        }

        $current = $this->fieldValues[$ownerNameId] ?? null;
        if ($current === null || trim((string) $current) === '') {
            $this->fieldValues[$ownerNameId] = $name;
        }
    }

    public function updatedProvinceId(): void
    {
        $this->district_id = null;
        $this->local_level_id = null;
    }

    public function updatedDistrictId(): void
    {
        $this->local_level_id = null;
    }

    public function submit(ListingService $service): void
    {
        if ($this->listing === null && RegistrationEligibilityResolver::userCanRegister(auth()->user()) === false) {
            abort(403);
        }

        if ($this->readonly) {
            abort(403);
        }

        $this->validateForm();

        $attrs = $this->fixedAttributes();
        $fieldInputs = $this->collectFieldInputs();
        $fixedImages = $this->fixedImages();

        $user = auth()->user();
        abort_unless($user, 401);

        if ($this->listing === null) {
            $this->listing = $service->submit($user, $attrs, $fieldInputs, $fixedImages);
            session()->flash('status', __('ncda_business_directory.flash.submitted'));

            return;
        }

        if ($this->listing->isRejected()) {
            $this->authorize('resubmit', $this->listing);
            $this->listing = $service->resubmit($this->listing, $attrs, $fieldInputs, $fixedImages);
            session()->flash('status', __('ncda_business_directory.flash.resubmitted'));

            return;
        }

        $this->authorize('update', $this->listing);
        $this->listing = $service->update($this->listing, $attrs, $fieldInputs, $fixedImages);
        session()->flash('status', __('ncda_business_directory.flash.updated'));
    }

    /**
     * Collect the fixed banner/profile uploads in the shape ListingService
     * expects. A null value leaves the existing image untouched.
     *
     * @return array<string, mixed>
     */
    private function fixedImages(): array
    {
        return [
            'banner_image' => $this->banner_image ?: null,
            'profile_image' => $this->profile_image ?: null,
        ];
    }

    private function validateForm(): void
    {
        $rules = [
            'business_name' => ['required', 'string', 'max:160'],
            'phone_primary' => ['required', 'string', 'max:32'],
            'category_id' => ['required', 'integer', 'exists:ncda_business_categories,id'],
        ];

        // The full province → district → local_level cascade is REQUIRED, and
        // is no longer relaxed by the tenant's `location_required_depth`
        // setting. Since 2026-07-14 the cascade IS the business address (the
        // free-text `address_line` field was retired), so a listing missing any
        // level has no usable address at all and drops out of every location
        // filter. `location_required_depth` still drives how deep the ADMIN
        // moderation UI renders the picker; it can no longer make a member's
        // own submission partial. Mirrors StoreMyNcdaBusinessListingRequest.
        $rules['province_id'] = ['required', 'integer', 'exists:provinces,id'];
        $rules['district_id'] = ['required', 'integer', 'exists:districts,id'];
        $rules['local_level_id'] = ['required', 'integer', 'exists:local_levels,id'];

        if ($this->gpsEnabled()) {
            $rules['gps_lat'] = ['nullable', 'numeric', 'between:-90,90'];
            $rules['gps_lng'] = ['nullable', 'numeric', 'between:-180,180'];
        }

        // Banner + profile are required on create, optional on edit. Once a
        // listing exists the member already supplied them at create time, so an
        // edit only replaces an image when a new file is uploaded (the service
        // preserves the existing file on null). This mirrors the API contract
        // in StoreMyNcdaBusinessListingRequest (required POST / nullable PATCH).
        $isCreate = $this->listing === null;
        $rules['banner_image'] = [$isCreate ? 'required' : 'nullable', 'image', 'max:5120'];
        $rules['profile_image'] = [$isCreate ? 'required' : 'nullable', 'image', 'max:5120'];

        foreach (NcdaBusinessListingFieldDefinition::query()->where('is_required', true)->get() as $def) {
            if ($def->type === NcdaBusinessListingFieldDefinition::TYPE_IMAGE) {
                $alreadyHasImage = $this->listing
                    && $this->listing->fieldValues
                        ->firstWhere('field_definition_id', $def->id)?->value_image_path;
                if (! $alreadyHasImage) {
                    $rules['fieldImages.'.$def->id] = ['required'];
                }
            } else {
                $rules['fieldValues.'.$def->id] = ['required'];
            }
        }

        $this->validate($rules);
    }

    /**
     * @return array<string, mixed>
     */
    private function fixedAttributes(): array
    {
        return [
            'business_name' => $this->business_name,
            'category_id' => $this->category_id,
            'phone_primary' => $this->phone_primary,
            'province_id' => $this->province_id,
            'district_id' => $this->district_id,
            'local_level_id' => $this->local_level_id,
            'gps_lat' => $this->gps_lat,
            'gps_lng' => $this->gps_lng,
        ];
    }

    /**
     * Build the EAV input array consumed by ListingService::submit/update/resubmit.
     * Walks every field definition (no `is_active` column — Phase 3 corrected
     * that), so admin-disabled fields are filtered upstream by deletion.
     *
     * @return array<int, array<string, mixed>>
     */
    private function collectFieldInputs(): array
    {
        $inputs = [];

        foreach (NcdaBusinessListingFieldDefinition::query()->orderBy('sort_order')->get() as $def) {
            $entry = ['field_definition_id' => $def->id];

            if ($def->type === NcdaBusinessListingFieldDefinition::TYPE_NUMBER) {
                $entry['value_number'] = $this->fieldValues[$def->id] ?? null;
            } elseif ($def->type === NcdaBusinessListingFieldDefinition::TYPE_IMAGE) {
                if (isset($this->fieldImages[$def->id]) && $this->fieldImages[$def->id]) {
                    $entry['value_image'] = $this->fieldImages[$def->id];
                }
            } else {
                $entry['value_text'] = $this->fieldValues[$def->id] ?? null;
            }

            $inputs[] = $entry;
        }

        return $inputs;
    }

    /**
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        return (array) (AppSetting::query()->where('key', 'ncda_business_directory')->first()?->value_json ?? []);
    }

    private function gpsEnabled(): bool
    {
        return (bool) ($this->settings()['gps_enabled'] ?? false);
    }

    public function render(): View
    {
        if ($this->registrationBlocked) {
            return view('livewire.user.ncda-business-listing.blocked')
                ->layout('layouts.dashboard');
        }

        $definitions = NcdaBusinessListingFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.user.ncda-business-listing.form', [
            'definitions' => $definitions,
            'gpsEnabled' => $this->gpsEnabled(),
            // Always render the FULL province → district → local_level cascade
            // on the member's own apply form: validateForm() requires all three
            // now, and the shared <x-ncda-business-directory.listing-form-fields>
            // component only renders the district select at depth
            // `district|local_level` and the local-level select at depth
            // `local_level`. Passing the tenant's `location_required_depth`
            // here (default `district`) would hide the local-level input while
            // still demanding it — an unsubmittable form. The tenant setting
            // still governs the ADMIN create-on-behalf form, where a moderator
            // may legitimately only know the district.
            'locationDepth' => 'local_level',
            'readonly' => $this->readonly,
            'listing' => $this->listing,
        ])->layout('layouts.dashboard');
    }
}
