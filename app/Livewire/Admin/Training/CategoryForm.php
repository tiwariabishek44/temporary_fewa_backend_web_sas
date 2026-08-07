<?php

namespace App\Livewire\Admin\Training;

use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\TrainingCategory;
use App\Support\Settings\Settings;
use Livewire\Component;

class CategoryForm extends Component
{
    use GeneratesUniqueSlugs;
    use InteractsWithToasts;

    public ?int $categoryId = null;

    public string $name_en = '';

    public ?string $name_ne = null;

    public ?string $description_en = null;

    public ?string $description_ne = null;

    // Layer B/C (dynamic i18n): the third language slot, only rendered +
    // validated when 'ko' is active in the registry (Settings::supportedLocales()).
    // Persists into the canonical `name`/`description` JSON columns and surfaces
    // via the `*_ko` generated columns. KO is optional.
    public ?string $name_ko = null;

    public ?string $description_ko = null;

    public bool $koActive = false;

    public bool $is_active = true;

    public function mount(?int $id = null): void
    {
        if ($id) {
            $cat = TrainingCategory::query()->findOrFail($id);
            $this->categoryId = $cat->id;
            $this->fill($cat->only([
                'name_en', 'name_ne', 'description_en', 'description_ne', 'is_active',
            ]));
            $this->name_ko = $cat->name_ko;
            $this->description_ko = $cat->description_ko;
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    protected function rules(): array
    {
        $rules = [
            'name_en' => ['required', 'string', 'max:150'],
            'name_ne' => ['nullable', 'string', 'max:150'],
            'description_en' => ['nullable', 'string'],
            'description_ne' => ['nullable', 'string'],
            'is_active' => ['boolean'],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['name_ko'] = ['nullable', 'string', 'max:150'];
            $rules['description_ko'] = ['nullable', 'string'];
        }

        return $rules;
    }

    public function save(): void
    {
        $this->validate();

        $cat = $this->categoryId
            ? TrainingCategory::query()->findOrFail($this->categoryId)
            : new TrainingCategory;

        // Layer B (dynamic i18n): write the canonical `{base}` JSON maps instead
        // of the (now read-only generated) `_en`/`_ne`/`_ko` columns — going
        // through a model instance (never a builder ->update([...]) that would
        // hit the read-only generated columns). KO is preserved from the stored
        // value when the language is inactive.
        $nameKo = $this->koActive ? $this->name_ko : ($cat->translations('name')['ko'] ?? null);
        $descriptionKo = $this->koActive ? $this->description_ko : ($cat->translations('description')['ko'] ?? null);

        $cat->fill([
            'name' => ['en' => $this->name_en, 'ne' => $this->name_ne ?: null, 'ko' => $nameKo ?: null],
            'description' => ['en' => $this->description_en ?: null, 'ne' => $this->description_ne ?: null, 'ko' => $descriptionKo ?: null],
            'slug' => $this->generateUniqueSlug($this->name_en, TrainingCategory::class, $this->categoryId),
            'is_active' => $this->is_active,
        ]);
        $cat->save();

        if ($this->categoryId) {
            $this->toastSuccess('Category updated.');
        } else {
            $this->categoryId = $cat->id;
            $this->toastSuccess('Category created.');
        }

        $this->redirect(route('admin.training.index', ['tab' => 'categories']), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.training.category-form')
            ->layout('layouts.dashboard', ['title' => __('training.title_category_form')]);
    }
}
