<?php

namespace App\Livewire\Admin\NcdaBusinessDirectory;

use App\Models\AdminUser;
use App\Models\AppSetting;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Models\User;
use App\Services\NcdaBusinessDirectory\ListingService;
use App\Support\NcdaBusinessDirectory\RegistrationEligibilityResolver;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Admin create-on-behalf page for the NCDA business directory fork.
 *
 * Owner picker is restricted to users who don't already have a listing
 * (DB enforces unique(user_id)). Form rules mirror the member form
 * exactly: location depth + GPS toggle + is_required EAV fields are all
 * driven by app_settings.ncda_business_directory + NcdaBusinessListingFieldDefinition.
 *
 * The created listing publishes as `active` regardless of the tenant's
 * `auto_approve` setting — admin authority is treated as implicit approval.
 */
class Create extends Component
{
    use WithFileUploads;

    public ?int $userId = null;

    public ?int $category_id = null;

    public string $business_name = '';

    public string $phone_primary = '';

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

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.moderate')) {
            abort(403);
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
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.moderate')) {
            abort(403);
        }

        $this->validate($this->rules());

        /** @var User $owner */
        $owner = User::query()->findOrFail($this->userId);

        /** @var AdminUser $admin */
        $admin = auth('admin')->user();

        $listing = $service->createByAdmin(
            $owner,
            $admin,
            $this->fixedAttributes(),
            $this->collectFieldInputs(),
            [
                'banner_image' => $this->banner_image ?: null,
                'profile_image' => $this->profile_image ?: null,
            ],
        );

        session()->flash('ok', __('ncda_business_directory.admin.created_ok'));
        $this->redirectRoute('admin.ncda-business-directory.show', ['listing' => $listing->id]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(): array
    {
        $depth = (string) ($this->settings()['location_required_depth'] ?? 'district');

        $rules = [
            'userId' => [
                'required',
                'integer',
                'exists:users,id',
                Rule::unique('ncda_business_listings', 'user_id'),
            ],
            'business_name' => ['required', 'string', 'max:160'],
            'phone_primary' => ['required', 'string', 'max:32'],
            'category_id' => ['required', 'integer', 'exists:ncda_business_categories,id'],
        ];

        if (in_array($depth, ['province', 'district', 'local_level'], true)) {
            $rules['province_id'] = ['required', 'integer', 'exists:provinces,id'];
        }
        if (in_array($depth, ['district', 'local_level'], true)) {
            $rules['district_id'] = ['required', 'integer', 'exists:districts,id'];
        }
        if ($depth === 'local_level') {
            $rules['local_level_id'] = ['required', 'integer', 'exists:local_levels,id'];
        }

        if ($this->gpsEnabled()) {
            $rules['gps_lat'] = ['nullable', 'numeric', 'between:-90,90'];
            $rules['gps_lng'] = ['nullable', 'numeric', 'between:-180,180'];
        }

        $rules['banner_image'] = ['nullable', 'image', 'max:5120'];
        $rules['profile_image'] = ['nullable', 'image', 'max:5120'];

        foreach (NcdaBusinessListingFieldDefinition::query()->where('is_required', true)->get() as $def) {
            if ($def->type === NcdaBusinessListingFieldDefinition::TYPE_IMAGE) {
                $rules['fieldImages.'.$def->id] = ['required'];
            } else {
                $rules['fieldValues.'.$def->id] = ['required'];
            }
        }

        return $rules;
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
        $membersOnly = RegistrationEligibilityResolver::membersOnly();

        // NOTE: the source module reads `User::whereDoesntHave('businessListing')`
        // via a HasOne relation declared on the User model. Adding an
        // equivalent `ncdaBusinessListing()` relation to the shared User
        // model is outside this task's scope (admin Livewire + views only),
        // so the same "exclude users who already have a listing" semantics
        // are expressed here as a plain subquery against the fork's own
        // `ncda_business_listings` table instead.
        $ownerQuery = User::query()
            ->whereNotIn('id', NcdaBusinessListing::query()->select('user_id'))
            ->orderBy('name');

        if ($membersOnly) {
            $ownerQuery->where('is_member', true);
        }

        /** @var Collection<int, User> $eligibleUsers */
        $eligibleUsers = $ownerQuery->get(['id', 'name', 'email']);

        $definitions = NcdaBusinessListingFieldDefinition::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.ncda-business-directory.create', [
            'eligibleUsers' => $eligibleUsers,
            'definitions' => $definitions,
            'gpsEnabled' => $this->gpsEnabled(),
            'locationDepth' => (string) ($this->settings()['location_required_depth'] ?? 'district'),
            'ownerPickerMembersOnly' => $membersOnly,
        ])->layout('layouts.dashboard');
    }
}
