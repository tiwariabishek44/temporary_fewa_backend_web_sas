<?php

namespace App\Livewire\Admin\Professionals;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ProfessionalCategory;
use App\Support\Settings\Settings;
use Illuminate\Validation\Rule;
use Livewire\Component;

class ProfessionalCategoryCreate extends Component
{
    use InteractsWithToasts;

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

    public function mount(): void
    {
        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function save()
    {
        $rules = [
            'key' => ['required', 'string', 'max:64', Rule::unique('professional_categories', 'key')],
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

        $data = $this->validate($rules);

        // Write the canonical `name`/`description` JSON base columns (the
        // `*_en`/`*_ne`/`*_ko` columns are STORED generated/read-only).
        ProfessionalCategory::query()->create([
            'key' => $data['key'],
            'name' => ['en' => $data['name_en'], 'ne' => $data['name_ne'] ?? null, 'ko' => $this->koActive ? ($data['name_ko'] ?? null) : null],
            'description' => ['en' => $data['description_en'] ?? null, 'ne' => $data['description_ne'] ?? null, 'ko' => $this->koActive ? ($data['description_ko'] ?? null) : null],
            'position' => $data['position'],
            'is_active' => $data['is_active'],
        ]);

        $this->toastSuccess(__('professionals.category_created'));

        $this->redirect(route('admin.professionals.index', ['tab' => 'categories']), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.professionals.professional-category-create')->layout('layouts.dashboard');
    }
}
