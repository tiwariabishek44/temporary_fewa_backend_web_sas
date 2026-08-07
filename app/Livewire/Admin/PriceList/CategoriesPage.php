<?php

namespace App\Livewire\Admin\PriceList;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PriceCategory;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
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

    // Layer B/C (dynamic i18n): KO slot, rendered + validated only when 'ko' is
    // active in the registry. Persists into the canonical `name` JSON column and
    // surfaces via the `name_ko` generated column. KO is always optional.
    public ?string $name_ko = null;

    public bool $koActive = false;

    public bool $is_active = true;

    public int $sort_order = 10;

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.categories.manage')) {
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
        $category = PriceCategory::findOrFail($id);

        $this->editingId = $id;
        $this->name_en = $category->name_en;
        $this->name_ne = $category->name_ne;
        $this->name_ko = $category->translations('name')['ko'] ?? null;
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
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.categories.manage')) {
            abort(403);
        }

        $this->validate();

        $category = $this->editingId !== null
            ? PriceCategory::findOrFail($this->editingId)
            : new PriceCategory;

        // Layer B (dynamic i18n): write the canonical `name` JSON map instead of
        // the (now read-only generated) `_en`/`_ne`/`_ko` columns. KO is
        // preserved from the stored value when the language is inactive.
        $nameKo = $this->koActive
            ? ($this->name_ko ?: null)
            : ($category->translations('name')['ko'] ?? null);

        $category->fill([
            'name' => ['en' => $this->name_en, 'ne' => $this->name_ne ?: null, 'ko' => $nameKo],
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order,
        ])->save();

        $this->editingId = null;
        $this->showForm = false;
        $this->resetFormFields();
        $this->toastSuccess(__('price_list.category_saved'));
    }

    public function confirmDelete(int $id): void
    {
        $this->confirmDeleteId = $id;
    }

    public function delete(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.categories.manage')) {
            abort(403);
        }

        if ($this->confirmDeleteId === null) {
            return;
        }

        $category = PriceCategory::findOrFail($this->confirmDeleteId);

        // The FK is nullOnDelete — delete the category; the DB constraint
        // will null-out price_items.price_category_id for attached items.
        $category->delete();

        if ($this->editingId === $this->confirmDeleteId) {
            $this->editingId = null;
            $this->showForm = false;
            $this->resetFormFields();
        }

        $this->confirmDeleteId = null;
        $this->toastSuccess(__('price_list.category_deleted'));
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
        $categories = PriceCategory::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('livewire.admin.price-list.categories-page', [
            'categories' => $categories,
        ])->layout('layouts.dashboard');
    }

    private function resetFormFields(): void
    {
        $this->name_en = '';
        $this->name_ne = null;
        $this->name_ko = null;
        $this->is_active = true;
        $this->sort_order = 10;
    }

    /**
     * Swap the sort_order of $id with its neighbour in $direction
     * (-1 = up, +1 = down). No-op at the list boundaries.
     */
    private function swapOrder(int $id, int $direction): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'price_list.categories.manage')) {
            abort(403);
        }

        $categories = PriceCategory::query()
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

        PriceCategory::query()->whereKey($current->id)->update(['sort_order' => $neighbourOrder]);
        PriceCategory::query()->whereKey($neighbour->id)->update(['sort_order' => $currentOrder]);
    }
}
