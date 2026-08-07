<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PressReleaseCategory;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;

class PressReleaseCategoryForm extends Component
{
    use InteractsWithToasts;

    public ?PressReleaseCategory $pressReleaseCategory = null;

    /**
     * @var array{name_en:string,name_ne:?string}
     */
    public array $form = [
        'name_en' => '',
        'name_ne' => null,
    ];

    // Layer B/C (dynamic i18n): the KO slot for the category name. Rendered/
    // validated only when 'ko' is an ACTIVE registry language
    // (Settings::supportedLocales()); persists into the canonical `name` JSON
    // column and surfaces via the `name_ko` generated column. KO is optional.
    public ?string $name_ko = null;

    public bool $koActive = false;

    public bool $isActive = true;

    public function mount(?PressReleaseCategory $pressReleaseCategory = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.press_releases.manage'), 403);

        if ($pressReleaseCategory?->exists) {
            $this->pressReleaseCategory = $pressReleaseCategory;
            $this->form = [
                'name_en' => $pressReleaseCategory->name_en ?? '',
                'name_ne' => $pressReleaseCategory->name_ne,
            ];
            $this->name_ko = $pressReleaseCategory->name_ko;
            $this->isActive = (bool) $pressReleaseCategory->is_active;
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function save(): mixed
    {
        $validated = $this->validate($this->rules(), [], $this->attributes())['form'];

        $category = $this->pressReleaseCategory ?? new PressReleaseCategory;

        if (! $this->pressReleaseCategory) {
            $category->slug = $this->generateUniqueSlug($validated['name_en']);
        }

        // Layer B (dynamic i18n): write the canonical `name` JSON map. The
        // `name_en`/`name_ne`/`name_ko` columns are STORED generated (read-only).
        // KO is collected only when active; otherwise the existing KO value is
        // preserved so toggling KO off never wipes translated content.
        $nameKo = $this->koActive ? ($this->name_ko ?: null) : ($category->translations('name')['ko'] ?? null);

        $category->fill([
            'name' => ['en' => $validated['name_en'], 'ne' => ($validated['name_ne'] ?? null) ?: null, 'ko' => $nameKo],
            'is_active' => $this->isActive,
        ])->save();

        $this->pressReleaseCategory = $category;

        $this->toastSuccess(__('press_releases.admin.categories.notifications.saved'));

        return $this->redirectRoute('admin.press-releases.index', ['tab' => 'categories'], true);
    }

    public function render(): View
    {
        return view('livewire.admin.cms.press-release-category-form', [
            'isEdit' => $this->pressReleaseCategory !== null,
        ])->layout('layouts.dashboard', [
            'title' => __('press_releases.admin.categories.title'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        $rules = [
            'form.name_en' => ['required', 'string', 'max:150'],
            'form.name_ne' => ['nullable', 'string', 'max:150'],
            'isActive' => ['boolean'],
        ];

        // KO is always optional; rules exist only when the language is active.
        if ($this->koActive) {
            $rules['name_ko'] = ['nullable', 'string', 'max:150'];
        }

        return $rules;
    }

    /**
     * @return array<string,string>
     */
    protected function attributes(): array
    {
        return [
            'form.name_en' => __('press_releases.admin.categories.fields.name_en'),
            'form.name_ne' => __('press_releases.admin.categories.fields.name_ne'),
            'isActive' => __('press_releases.admin.categories.fields.is_active'),
        ];
    }

    private function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $suffix = 1;

        while (PressReleaseCategory::where('slug', $slug)->exists()) {
            $suffix++;
            $slug = $base.'-'.$suffix;
        }

        return $slug;
    }
}
