<?php

namespace App\Livewire\Admin\Professionals;

use App\Livewire\Concerns\ProcessesCustomFieldDates;
use App\Models\District;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use App\Rules\ApproximateAspectRatio;
use App\Services\Professionals\ProfessionalFieldValidator;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Professionals\StoresProfessionalImages;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

class ProfessionalCreate extends Component
{
    use Concerns\WithLocationCascade;
    use ProcessesCustomFieldDates;
    use StoresProfessionalImages;
    use WithFileUploads;

    public ?int $professional_category_id = null;

    public string $full_name = '';

    public string $email = '';

    public ?string $phone = null;

    public string $license_number = '';

    public ?string $address = null;

    public ?string $city = null;

    public ?string $district = null;

    /** @var array<string, mixed> */
    public array $custom_fields = [];

    /** Square (1:1) profile picture — cropped client-side via Cropper.js. */
    public $photoUpload;

    /** Wide (16:9) cover picture — cropped client-side via Cropper.js. */
    public $coverUpload;

    public function updatedPhotoUpload(): void
    {
        $this->validateOnly('photoUpload', [
            'photoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', new ApproximateAspectRatio(1)],
        ]);
    }

    public function updatedCoverUpload(): void
    {
        $this->validateOnly('coverUpload', [
            'coverUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', new ApproximateAspectRatio(16 / 9)],
        ]);
    }

    /**
     * When the category changes on the create form, seed empty structured values
     * for any date-type field definitions so the composite-date widget gets
     * its expected buffer shape from the start.
     */
    public function updatedProfessionalCategoryId(): void
    {
        if (! $this->professional_category_id) {
            return;
        }

        $calendarConfig = DateFieldCalendarConfig::fromSettings();
        $category = ProfessionalCategory::query()
            ->with('fieldDefinitions')
            ->find($this->professional_category_id);

        foreach (($category?->fieldDefinitions ?? []) as $def) {
            if ($def->type === 'date' && ! isset($this->custom_fields[$def->key])) {
                $this->custom_fields[$def->key] = [
                    'calendar' => $calendarConfig->defaultCalendar,
                    'date'     => '',
                    'bs'       => ['y' => '', 'm' => '', 'd' => ''],
                ];
            }
        }
    }

    public function save(ProfessionalFieldValidator $fieldValidator)
    {
        $category = ProfessionalCategory::query()->with('fieldDefinitions')->findOrFail($this->professional_category_id);

        $rules = array_merge([
            'photoUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', new ApproximateAspectRatio(1)],
            'coverUpload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', new ApproximateAspectRatio(16 / 9)],
            'professional_category_id' => ['required', 'integer', 'exists:professional_categories,id'],
            'full_name' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
            'license_number' => ['required', 'string', 'max:64'],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'provinceId' => ['required', 'integer', Rule::exists('provinces', 'id')],
            'districtId' => ['required', 'integer', Rule::exists('districts', 'id')],
            'localLevelId' => ['nullable', 'integer', Rule::exists('local_levels', 'id')],
        ], $fieldValidator->rulesFor($category));

        $data = $this->validate($rules, [], [
            'provinceId' => __('professionals.field_province'),
            'districtId' => __('professionals.field_district_real'),
            'localLevelId' => __('professionals.field_local_level'),
        ]);

        if (! $this->assertLocationIntegrity()) {
            return;
        }

        // Route date fields through the handler; keep non-date fields as-is.
        $tenantDefault = DateFieldCalendarConfig::fromSettings()->defaultCalendar;
        $customFields = $this->processCustomFieldDates($category->fieldDefinitions->keyBy('key'), $this->custom_fields, $tenantDefault);

        $professional = Professional::query()->create([
            'professional_category_id' => $data['professional_category_id'],
            'status' => Professional::STATUS_PENDING,
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'license_number' => $data['license_number'],
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            // Keep writing a display name into the legacy free-text district for
            // backward-compat with any consumer still reading the string column.
            'district' => $this->districtId
                ? District::find($this->districtId)?->name_en
                : ($data['district'] ?? null),
            'province_id' => $this->provinceId,
            'district_id' => $this->districtId,
            'local_level_id' => $this->localLevelId ?: null,
            'custom_fields' => $customFields ?: null,
        ]);

        $this->persistProfessionalImages($professional);

        $this->toastSuccess(__('professionals.created'));

        $this->redirect(route('admin.professionals.index'), navigate: true);
    }

    public function render()
    {
        $category = $this->professional_category_id
            ? ProfessionalCategory::query()->with('fieldDefinitions')->find($this->professional_category_id)
            : null;

        return view('livewire.admin.professionals.professional-form', array_merge([
            'mode' => 'create',
            'categories' => ProfessionalCategory::active()->get(),
            'fields' => $category?->fieldDefinitions ?? collect(),
            'currentPhotoUrl' => null,
            'currentCoverUrl' => null,
            'calendarConfig' => DateFieldCalendarConfig::fromSettings(),
        ], $this->locationViewData()))->layout('layouts.dashboard');
    }

}
