<?php

namespace App\Livewire\Admin\Activities;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ActivityCategory;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Component;

class CategoriesPage extends Component
{
    use InteractsWithToasts;

    public ?int $editingId = null;

    public bool $showForm = false;

    public ?int $confirmDeleteId = null;

    // Form fields
    public string $name_en = '';

    public ?string $name_ne = null;

    // Layer B/C (dynamic i18n): the KO slot for the category name. Rendered/
    // validated only when 'ko' is an ACTIVE registry language
    // (Settings::supportedLocales()); the value persists into the canonical
    // `name` JSON column and surfaces via the `name_ko` generated column.
    public ?string $name_ko = null;

    public bool $koActive = false;

    public bool $is_active = true;

    public int $sort_order = 10;

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.categories.manage')) {
            abort(403);
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        $rules = [
            'name_en' => ['required', 'string', 'max:160'],
            'name_ne' => ['nullable', 'string', 'max:160'],
            'is_active' => ['boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
        ];

        // KO is always optional (only en is required); rules exist only when the
        // language is active so an inactive KO input can never fail validation.
        if ($this->koActive) {
            $rules['name_ko'] = ['nullable', 'string', 'max:160'];
        }

        return $rules;
    }

    public function openCreate(): void
    {
        $this->editingId = null;
        $this->resetFormFields();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $category = ActivityCategory::findOrFail($id);

        $this->editingId = $id;
        $this->name_en = $category->name_en;
        $this->name_ne = $category->name_ne;
        $this->name_ko = $category->name_ko;
        $this->is_active = (bool) $category->is_active;
        $this->sort_order = (int) $category->sort_order;
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->editingId = null;
        $this->showForm = false;
        $this->resetFormFields();
    }

    public function save(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.categories.manage')) {
            abort(403);
        }

        $this->validate();

        // Layer B (dynamic i18n): write the canonical `name` JSON map. The
        // `name_en`/`name_ne`/`name_ko` columns are STORED generated (read-only).
        // KO is only collected when active; otherwise the existing KO value is
        // preserved so toggling KO off never wipes translated content.
        if ($this->editingId !== null) {
            $category = ActivityCategory::findOrFail($this->editingId);
            $nameKo = $this->koActive ? ($this->name_ko ?: null) : ($category->translations('name')['ko'] ?? null);
            $category->update([
                'name' => ['en' => $this->name_en, 'ne' => $this->name_ne ?: null, 'ko' => $nameKo],
                'is_active' => $this->is_active,
                'sort_order' => $this->sort_order,
            ]);
        } else {
            ActivityCategory::create([
                'name' => ['en' => $this->name_en, 'ne' => $this->name_ne ?: null, 'ko' => $this->koActive ? ($this->name_ko ?: null) : null],
                'slug' => $this->generateSlug($this->name_en),
                'is_active' => $this->is_active,
                'sort_order' => $this->sort_order,
            ]);
        }

        $this->editingId = null;
        $this->showForm = false;
        $this->resetFormFields();
        $this->toastSuccess(__('activities.category_saved'));
    }

    public function confirmDelete(int $id): void
    {
        $this->confirmDeleteId = $id;
    }

    public function delete(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.categories.manage')) {
            abort(403);
        }

        if ($this->confirmDeleteId === null) {
            return;
        }

        $category = ActivityCategory::findOrFail($this->confirmDeleteId);

        // The FK is nullOnDelete — delete the category; the DB constraint
        // will null-out activities.activity_category_id for attached activities.
        $category->delete();

        if ($this->editingId === $this->confirmDeleteId) {
            $this->editingId = null;
            $this->showForm = false;
            $this->resetFormFields();
        }

        $this->confirmDeleteId = null;
        $this->toastSuccess(__('activities.category_deleted'));
    }

    public function moveUp(int $id): void
    {
        $this->swapOrder($id, -1);
    }

    public function moveDown(int $id): void
    {
        $this->swapOrder($id, 1);
    }

    public function render(): View
    {
        $categories = ActivityCategory::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.activities.categories-page', [
            'categories' => $categories,
        ]);
    }

    private function resetFormFields(): void
    {
        $this->name_en = '';
        $this->name_ne = null;
        $this->name_ko = null;
        $this->is_active = true;
        $this->sort_order = 10;
    }

    private function generateSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $i = 2;

        while (ActivityCategory::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    /**
     * Swap the sort_order of $id with its neighbour in $direction
     * (-1 = up, +1 = down). No-op at the list boundaries.
     */
    private function swapOrder(int $id, int $direction): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.categories.manage')) {
            abort(403);
        }

        $categories = ActivityCategory::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'sort_order']);

        $index = $categories->search(fn ($c) => $c->id === $id);
        if ($index === false) {
            return;
        }

        $swapIndex = $index + $direction;
        if ($swapIndex < 0 || $swapIndex >= $categories->count()) {
            return;
        }

        $current = $categories[$index];
        $neighbour = $categories[$swapIndex];

        $currentOrder = (int) $current->sort_order;
        $neighbourOrder = (int) $neighbour->sort_order;

        // Equal sort_orders: spread them so the swap is observable.
        if ($currentOrder === $neighbourOrder) {
            $base = $currentOrder * 2;
            $currentOrder = $base;
            $neighbourOrder = $base + 1;
            if ($direction < 0) {
                [$currentOrder, $neighbourOrder] = [$neighbourOrder, $currentOrder];
            }
        }

        ActivityCategory::query()->whereKey($current->id)->update(['sort_order' => $neighbourOrder]);
        ActivityCategory::query()->whereKey($neighbour->id)->update(['sort_order' => $currentOrder]);
    }
}
