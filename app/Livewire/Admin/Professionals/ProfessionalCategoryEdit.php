<?php

namespace App\Livewire\Admin\Professionals;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ProfessionalCategory;
use App\Support\Settings\Settings;
use Illuminate\Validation\Rule;
use Livewire\Component;

class ProfessionalCategoryEdit extends Component
{
    use InteractsWithToasts;

    public ProfessionalCategory $category;

    public string $key = '';

    public string $name_en = '';

    public ?string $name_ne = null;

    public ?string $description_en = null;

    public ?string $description_ne = null;

    // Layer B (dynamic i18n): KO slot for name/description, gated by the active
    // registry languages; persists into the canonical `name`/`description` JSON
    // columns and surfaces via the `*_ko` generated columns.
    public ?string $name_ko = null;

    public ?string $description_ko = null;

    public bool $koActive = false;

    public int $position = 0;

    public bool $is_active = true;

    public function mount(int $id): void
    {
        $this->category = ProfessionalCategory::query()->findOrFail($id);
        $this->key = $this->category->key;
        $this->name_en = $this->category->name_en;
        $this->name_ne = $this->category->name_ne;
        $this->name_ko = $this->category->name_ko;
        $this->description_en = $this->category->description_en;
        $this->description_ne = $this->category->description_ne;
        $this->description_ko = $this->category->description_ko;
        $this->position = $this->category->position;
        $this->is_active = $this->category->is_active;
        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function save()
    {
        $rules = [
            'key' => ['required', 'string', 'max:64', Rule::unique('professional_categories', 'key')->ignore($this->category->id)],
            'name_en' => ['required', 'string', 'max:150'],
            'name_ne' => ['nullable', 'string', 'max:150'],
            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],
            'position' => ['integer'],
            'is_active' => ['boolean'],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['name_ko'] = ['nullable', 'string', 'max:150'];
            $rules['description_ko'] = ['nullable', 'string'];
        }

        $this->validate($rules);

        // When KO is inactive, preserve the existing KO value so toggling KO off
        // never wipes translated content. Write the canonical JSON base columns.
        $nameKo = $this->koActive ? $this->name_ko : ($this->category->translations('name')['ko'] ?? null);
        $descriptionKo = $this->koActive ? $this->description_ko : ($this->category->translations('description')['ko'] ?? null);

        $this->category->fill([
            'key' => $this->key,
            'name' => ['en' => $this->name_en, 'ne' => $this->name_ne, 'ko' => $nameKo],
            'description' => ['en' => $this->description_en, 'ne' => $this->description_ne, 'ko' => $descriptionKo],
            'position' => $this->position,
            'is_active' => $this->is_active,
        ])->save();

        $this->toastSuccess(__('professionals.category_updated'));

        $this->redirect(route('admin.professionals.index', ['tab' => 'categories']), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.professionals.professional-category-edit')->layout('layouts.dashboard');
    }
}
