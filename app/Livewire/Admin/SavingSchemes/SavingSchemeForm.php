<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SavingSchemeForm extends Component
{
    #[Locked]
    public ?int $schemeId = null;

    public ?int $saving_scheme_category_id = null;

    public string $name_en = '';

    public string $name_ne = '';

    public ?string $interest_rate = null;

    public ?string $deposit_terms_en = null;

    public ?string $deposit_terms_ne = null;

    public ?string $description_en = null;

    public ?string $description_ne = null;

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry (Settings::supportedLocales()).
    // Persists into the canonical `name`/`deposit_terms`/`description` JSON
    // columns and surfaces via the `*_ko` generated columns. KO is optional.
    public ?string $name_ko = null;

    public ?string $deposit_terms_ko = null;

    public ?string $description_ko = null;

    public bool $koActive = false;

    public string $status = 'active';

    public bool $is_published = false;

    public int $sort_order = 0;

    public function mount(?int $schemeId = null): void
    {
        $admin = auth('admin')->user();
        $this->schemeId = $schemeId;

        if ($schemeId) {
            abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.update'), 403);
            $scheme = SavingScheme::query()->findOrFail($schemeId);
            $this->fill($scheme->only([
                'saving_scheme_category_id', 'name_en', 'name_ne', 'interest_rate',
                'deposit_terms_en', 'deposit_terms_ne', 'description_en', 'description_ne',
                'status', 'is_published', 'sort_order',
            ]));
            $this->name_ko = $scheme->name_ko;
            $this->deposit_terms_ko = $scheme->deposit_terms_ko;
            $this->description_ko = $scheme->description_ko;
        } else {
            abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.create'), 403);
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    protected function rules(): array
    {
        $rules = [
            'saving_scheme_category_id' => ['required', 'integer', 'exists:saving_scheme_categories,id'],
            'name_en' => ['required', 'string', 'max:200'],
            'name_ne' => ['required', 'string', 'max:200'],
            'interest_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'deposit_terms_en' => ['nullable', 'string', 'max:2000'],
            'deposit_terms_ne' => ['nullable', 'string', 'max:2000'],
            'description_en' => ['nullable', 'string', 'max:5000'],
            'description_ne' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', 'in:draft,active,closed'],
            'is_published' => ['boolean'],
            'sort_order' => ['integer', 'min:0'],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['name_ko'] = ['nullable', 'string', 'max:200'];
            $rules['deposit_terms_ko'] = ['nullable', 'string', 'max:2000'];
            $rules['description_ko'] = ['nullable', 'string', 'max:5000'];
        }

        return $rules;
    }

    public function save(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), $this->schemeId ? 'saving_schemes.update' : 'saving_schemes.create'), 403);

        $data = $this->validate();

        $scheme = $this->schemeId
            ? SavingScheme::query()->findOrFail($this->schemeId)
            : new SavingScheme(['created_by_admin_id' => auth('admin')->id()]);

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps instead
        // of the (now read-only generated) `_en`/`_ne`/`_ko` columns. KO is
        // preserved from the stored value when the language is inactive.
        $nameKo = $this->koActive ? ($data['name_ko'] ?? null) : ($scheme->translations('name')['ko'] ?? null);
        $depositKo = $this->koActive ? ($data['deposit_terms_ko'] ?? null) : ($scheme->translations('deposit_terms')['ko'] ?? null);
        $descriptionKo = $this->koActive ? ($data['description_ko'] ?? null) : ($scheme->translations('description')['ko'] ?? null);

        $data = collect($data)->except([
            'name_en', 'name_ne', 'name_ko',
            'deposit_terms_en', 'deposit_terms_ne', 'deposit_terms_ko',
            'description_en', 'description_ne', 'description_ko',
        ])->all();

        $data['name'] = ['en' => $this->name_en, 'ne' => $this->name_ne, 'ko' => $nameKo];
        $data['deposit_terms'] = ['en' => $this->deposit_terms_en, 'ne' => $this->deposit_terms_ne, 'ko' => $depositKo];
        $data['description'] = ['en' => $this->description_en, 'ne' => $this->description_ne, 'ko' => $descriptionKo];

        $scheme->fill($data);
        $scheme->syncPublishState();
        $scheme->save();

        session()->flash('saving_schemes_status', __('saving_schemes.saved'));
        $this->redirectRoute('admin.saving-schemes.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.saving-schemes.saving-scheme-form', [
            'categories' => SavingSchemeCategory::query()->active()->get(),
        ])->layout('layouts.dashboard', ['title' => $this->schemeId ? __('saving_schemes.edit_scheme') : __('saving_schemes.create_scheme')]);
    }
}
