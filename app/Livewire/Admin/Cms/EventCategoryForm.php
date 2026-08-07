<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\AutoAssignsOrderIndex;
use App\Livewire\Concerns\GeneratesUniqueSlugs;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\EventCategory;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class EventCategoryForm extends Component
{
    use AutoAssignsOrderIndex;
    use GeneratesUniqueSlugs;
    use InteractsWithToasts;

    public ?EventCategory $eventCategory = null;

    /**
     * @var array{name_en:string,name_ne:?string,is_active:bool}
     */
    public array $form = [
        'name_en' => '',
        'name_ne' => null,
        'is_active' => true,
    ];

    // Layer B/C (dynamic i18n): the KO slot for the category name. Rendered/
    // validated only when 'ko' is an ACTIVE registry language
    // (Settings::supportedLocales()); persists into the canonical `name` JSON
    // column and surfaces via the `name_ko` generated column. KO is optional.
    public ?string $name_ko = null;

    public bool $koActive = false;

    public function mount(?EventCategory $eventCategory = null): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.events.manage'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);

        // Livewire resolves `?EventCategory` via the IoC container, yielding a
        // fresh empty model (not null) on the create route. Use `exists` to
        // distinguish edit mode.
        if (! $eventCategory?->exists) {
            return;
        }

        $this->eventCategory = $eventCategory;

        $this->form = [
            'name_en' => $eventCategory->name_en ?? '',
            'name_ne' => $eventCategory->name_ne,
            'is_active' => (bool) $eventCategory->is_active,
        ];
        $this->name_ko = $eventCategory->name_ko;
    }

    public function save(): mixed
    {
        $validated = $this->validate($this->rules(), [], $this->attributes())['form'];

        $category = $this->eventCategory ?? new EventCategory;

        if (! $this->eventCategory) {
            $category->slug = $this->generateUniqueSlug($validated['name_en'], EventCategory::class);
            $category->order_index = $this->nextOrderIndex(EventCategory::class);
        }

        // Layer B (dynamic i18n): write the canonical `name` JSON map. The
        // `name_en`/`name_ne`/`name_ko` columns are STORED generated (read-only).
        // KO is collected only when active; otherwise the existing KO value is
        // preserved so toggling KO off never wipes translated content.
        $nameKo = $this->koActive ? ($this->name_ko ?: null) : ($category->translations('name')['ko'] ?? null);

        $category->fill([
            'name' => ['en' => $validated['name_en'], 'ne' => ($validated['name_ne'] ?? null) ?: null, 'ko' => $nameKo],
            'is_active' => $validated['is_active'],
        ])->save();

        $this->eventCategory = $category;

        $this->toastSuccess(__('events.admin.categories.notifications.saved'));

        return $this->redirectRoute('admin.events.index', ['tab' => 'categories'], true);
    }

    public function render(): View
    {
        return view('livewire.admin.cms.event-category-form', [
            'isEdit' => $this->eventCategory !== null,
        ])->layout('layouts.dashboard', [
            'title' => __('events.admin.categories.title'),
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

            'form.is_active' => ['boolean'],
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
            'form.name_en' => __('events.admin.categories.fields.name_en'),
            'form.name_ne' => __('events.admin.categories.fields.name_ne'),
            'form.is_active' => __('events.admin.categories.fields.is_active'),
        ];
    }
}
