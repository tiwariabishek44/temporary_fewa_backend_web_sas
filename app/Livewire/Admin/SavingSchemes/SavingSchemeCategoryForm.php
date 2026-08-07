<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Models\SavingSchemeCategory;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SavingSchemeCategoryForm extends Component
{
    #[Locked]
    public ?int $categoryId = null;

    public string $name_en = '';

    public string $name_ne = '';

    public ?string $description_en = null;

    public ?string $description_ne = null;

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry (Settings::supportedLocales()).
    // Persists into the canonical `name`/`description` JSON columns and surfaces
    // via the `*_ko` generated columns. KO is optional.
    public ?string $name_ko = null;

    public ?string $description_ko = null;

    public bool $koActive = false;

    public int $position = 0;

    public bool $is_active = true;

    public function mount(?int $categoryId = null): void
    {
        $admin = auth('admin')->user();
        $this->categoryId = $categoryId;

        if ($categoryId) {
            abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.update'), 403);
            $cat = SavingSchemeCategory::query()->findOrFail($categoryId);
            $this->fill($cat->only(['name_en', 'name_ne', 'description_en', 'description_ne', 'position', 'is_active']));
            $this->name_ko = $cat->name_ko;
            $this->description_ko = $cat->description_ko;
        } else {
            abort_unless(PermissionHelper::adminCan($admin, 'saving_schemes.create'), 403);
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    protected function rules(): array
    {
        $rules = [
            'name_en' => ['required', 'string', 'max:150'],
            'name_ne' => ['required', 'string', 'max:150'],
            'description_en' => ['nullable', 'string', 'max:2000'],
            'description_ne' => ['nullable', 'string', 'max:2000'],
            'position' => ['integer', 'min:0'],
            'is_active' => ['boolean'],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['name_ko'] = ['nullable', 'string', 'max:150'];
            $rules['description_ko'] = ['nullable', 'string', 'max:2000'];
        }

        return $rules;
    }

    public function save(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), $this->categoryId ? 'saving_schemes.update' : 'saving_schemes.create'), 403);

        $data = $this->validate();

        $cat = $this->categoryId
            ? SavingSchemeCategory::query()->findOrFail($this->categoryId)
            : new SavingSchemeCategory;

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps instead
        // of the (now read-only generated) `_en`/`_ne`/`_ko` columns. KO is
        // preserved from the stored value when the language is inactive.
        $nameKo = $this->koActive ? ($data['name_ko'] ?? null) : ($cat->translations('name')['ko'] ?? null);
        $descriptionKo = $this->koActive ? ($data['description_ko'] ?? null) : ($cat->translations('description')['ko'] ?? null);

        $data = collect($data)->except([
            'name_en', 'name_ne', 'name_ko',
            'description_en', 'description_ne', 'description_ko',
        ])->all();

        $data['name'] = ['en' => $this->name_en, 'ne' => $this->name_ne, 'ko' => $nameKo ?: null];
        $data['description'] = ['en' => $this->description_en ?: null, 'ne' => $this->description_ne ?: null, 'ko' => $descriptionKo ?: null];

        $cat->fill($data)->save();

        session()->flash('saving_schemes_status', __('saving_schemes.category_saved'));
        $this->redirectRoute('admin.saving-schemes.categories.index', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.saving-schemes.saving-scheme-category-form')
            ->layout('layouts.dashboard', ['title' => $this->categoryId ? __('saving_schemes.edit_category') : __('saving_schemes.create_category')]);
    }
}
