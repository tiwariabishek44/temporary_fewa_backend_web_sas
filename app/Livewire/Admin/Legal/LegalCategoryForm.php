<?php

namespace App\Livewire\Admin\Legal;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\LegalCategory;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;

class LegalCategoryForm extends Component
{
    use InteractsWithToasts;

    public ?LegalCategory $category = null;

    public string $nameEn = '';

    public string $nameNe = '';

    public ?string $descriptionEn = null;

    public ?string $descriptionNe = null;

    // Layer B (dynamic i18n): KO slot. Rendered/validated only when 'ko' is an
    // ACTIVE registry language; values persist into the canonical name/description
    // JSON columns and surface via the `*_ko` generated columns.
    public ?string $nameKo = null;

    public ?string $descriptionKo = null;

    public bool $koActive = false;

    public string $slug = '';

    public int $sortOrder = 0;

    public bool $isActive = true;

    public function mount(LegalCategory|int|null $category = null): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'legal.manage'), 403);

        if ($category instanceof LegalCategory) {
            $this->category = $category;
        } elseif (is_int($category)) {
            $this->category = LegalCategory::query()->findOrFail($category);
        }

        if ($this->category) {
            $this->nameEn = $this->category->name_en;
            $this->nameNe = $this->category->name_ne;
            $this->descriptionEn = $this->category->description_en;
            $this->descriptionNe = $this->category->description_ne;
            $this->nameKo = $this->category->name_ko;
            $this->descriptionKo = $this->category->description_ko;
            $this->slug = $this->category->slug;
            $this->sortOrder = (int) $this->category->sort_order;
            $this->isActive = (bool) $this->category->is_active;
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    protected function rules(): array
    {
        $id = $this->category?->id;

        $rules = [
            'nameEn' => ['required', 'string', 'max:200'],
            'nameNe' => ['required', 'string', 'max:200'],
            'descriptionEn' => ['nullable', 'string'],
            'descriptionNe' => ['nullable', 'string'],
            'slug' => ['required', 'string', 'max:160', Rule::unique('legal_categories', 'slug')->ignore($id)],
            'sortOrder' => ['integer', 'min:0'],
            'isActive' => ['boolean'],
        ];

        // KO is always optional (only en/ne are required); rules exist only when
        // the language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['nameKo'] = ['nullable', 'string', 'max:200'];
            $rules['descriptionKo'] = ['nullable', 'string'];
        }

        return $rules;
    }

    public function updatedNameEn(string $value): void
    {
        if ($this->category === null && $this->slug === '') {
            $this->slug = Str::slug($value);
        }
    }

    public function save(): void
    {
        $data = $this->validate();

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps. The
        // `{base}_en`/`{base}_ne`/`{base}_ko` columns are STORED generated
        // (read-only). KO is only collected when active; otherwise the existing
        // KO value is preserved so toggling KO off never wipes translated content.
        $nameKo = $this->koActive ? ($data['nameKo'] ?? null) : ($this->category?->translations('name')['ko'] ?? null);
        $descriptionKo = $this->koActive ? ($data['descriptionKo'] ?? null) : ($this->category?->translations('description')['ko'] ?? null);

        $payload = [
            'name' => ['en' => $data['nameEn'], 'ne' => $data['nameNe'], 'ko' => $nameKo],
            'description' => ['en' => $data['descriptionEn'], 'ne' => $data['descriptionNe'], 'ko' => $descriptionKo],
            'slug' => $data['slug'],
            'sort_order' => $data['sortOrder'],
            'is_active' => $data['isActive'],
        ];

        if ($this->category) {
            $this->category->fill($payload)->save();
        } else {
            $this->category = LegalCategory::query()->create($payload);
        }

        $this->toastSuccess(__('legal.admin.toasts.category_saved'));

        // Defensive — Task 9 mounts the index route. Until then, no-op the redirect.
        if (Route::has('admin.legal.index')) {
            $this->redirect(route('admin.legal.index', ['tab' => 'categories']), navigate: true);
        }
    }

    public function render(): View
    {
        $heading = $this->category !== null
            ? __('legal.admin.category_edit_title')
            : __('legal.admin.category_create_title');

        return view('livewire.admin.legal.legal-category-form', [
            'heading' => $heading,
        ])->layout('layouts.dashboard', [
            'title' => $heading,
        ]);
    }
}
