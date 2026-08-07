<?php

namespace App\Livewire\Admin\Accounting;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AccountingCategory;
use App\Services\Accounting\CategoryService;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Two-column manager (income left, expense right) with up/down reorder.
 *
 * No sortable library is bundled in this repo (per package.json check) so
 * we provide explicit Move Up / Move Down buttons. Inline edit happens via
 * a slide-down form attached to each row.
 */
class CategoryManager extends Component
{
    use InteractsWithToasts;

    public ?int $editingId = null;

    public ?string $creatingType = null;

    // Form fields
    public string $type = AccountingCategory::TYPE_INCOME;

    public string $name_en = '';

    public string $name_ne = '';

    // Layer B/C (dynamic i18n): the KO slot, rendered + validated only when 'ko'
    // is active in the registry. Persists into the canonical `name` JSON column
    // and surfaces via the `name_ko` generated column. KO is optional.
    public string $name_ko = '';

    public bool $koActive = false;

    public ?int $parent_id = null;

    public string $color = '';

    public string $icon = '';

    public bool $is_active = true;

    public function mount(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function startCreate(string $type): void
    {
        $this->resetForm();
        $this->creatingType = $type;
        $this->type = $type;
    }

    public function startEdit(int $id): void
    {
        $cat = AccountingCategory::query()->findOrFail($id);
        $this->editingId = $cat->id;
        $this->creatingType = null;
        $this->type = $cat->type;
        $this->name_en = (string) $cat->name_en;
        $this->name_ne = (string) ($cat->name_ne ?? '');
        $this->name_ko = (string) ($cat->name_ko ?? '');
        $this->parent_id = $cat->parent_id;
        $this->color = (string) ($cat->color ?? '');
        $this->icon = (string) ($cat->icon ?? '');
        $this->is_active = (bool) $cat->is_active;
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        $rules = [
            'type' => 'required|in:income,expense',
            'name_en' => 'required|string|max:150',
            'name_ne' => 'nullable|string|max:150',
            'parent_id' => 'nullable|integer|exists:accounting_categories,id',
            'color' => 'nullable|string|max:7',
            'icon' => 'nullable|string|max:50',
            'is_active' => 'boolean',
        ];

        // KO is always optional; validate/persist it only when the language is active.
        if ($this->koActive) {
            $rules['name_ko'] = 'nullable|string|max:150';
        }

        $data = $this->validate($rules);

        try {
            if ($this->editingId) {
                $cat = AccountingCategory::query()->findOrFail($this->editingId);
                app(CategoryService::class)->update($cat, $data);
                $this->toastSuccess(__('accounting.toasts.category_updated'));
            } else {
                app(CategoryService::class)->create($data);
                $this->toastSuccess(__('accounting.toasts.category_created'));
            }
        } catch (\InvalidArgumentException $e) {
            $this->toastError($e->getMessage());

            return;
        }

        $this->resetForm();
    }

    public function delete(int $id): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        $cat = AccountingCategory::query()->findOrFail($id);

        try {
            app(CategoryService::class)->delete($cat);
        } catch (\InvalidArgumentException $e) {
            $this->toastError($e->getMessage());

            return;
        }

        $this->toastSuccess(__('accounting.toasts.category_deleted'));

        if ($this->editingId === $id) {
            $this->resetForm();
        }
    }

    public function moveUp(int $id): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        $cat = AccountingCategory::query()->findOrFail($id);
        $this->swap($cat, -1);
    }

    public function moveDown(int $id): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        $cat = AccountingCategory::query()->findOrFail($id);
        $this->swap($cat, 1);
    }

    public function toggleActive(int $id): void
    {
        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.manage_categories'), 403);

        $cat = AccountingCategory::query()->findOrFail($id);
        app(CategoryService::class)->update($cat, ['is_active' => ! $cat->is_active]);

        $this->toastSuccess(__('accounting.toasts.category_updated'));
    }

    public function render(): View
    {
        return view('livewire.admin.accounting.category-manager', [
            'incomeCategories' => $this->categoriesGrouped(AccountingCategory::TYPE_INCOME),
            'expenseCategories' => $this->categoriesGrouped(AccountingCategory::TYPE_EXPENSE),
            'parentOptions' => AccountingCategory::query()
                ->where('type', $this->type)
                ->whereNull('parent_id')
                ->ordered()
                ->get(),
        ])->layout('layouts.dashboard', ['title' => __('accounting.categories.title')]);
    }

    /**
     * @return Collection<int, AccountingCategory>
     */
    private function categoriesGrouped(string $type): Collection
    {
        return AccountingCategory::query()
            ->ofType($type)
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->ordered()])
            ->ordered()
            ->get();
    }

    private function swap(AccountingCategory $cat, int $direction): void
    {
        $siblings = AccountingCategory::query()
            ->where('type', $cat->type)
            ->where(function ($q) use ($cat) {
                if ($cat->parent_id === null) {
                    $q->whereNull('parent_id');
                } else {
                    $q->where('parent_id', $cat->parent_id);
                }
            })
            ->ordered()
            ->get();

        $ids = $siblings->pluck('id')->all();
        $currentIndex = array_search($cat->id, $ids, true);
        $newIndex = $currentIndex + $direction;

        if ($currentIndex === false || $newIndex < 0 || $newIndex >= count($ids)) {
            return;
        }

        [$ids[$currentIndex], $ids[$newIndex]] = [$ids[$newIndex], $ids[$currentIndex]];

        app(CategoryService::class)->reorder($cat->type, $ids);
    }

    private function resetForm(): void
    {
        $this->editingId = null;
        $this->creatingType = null;
        $this->name_en = '';
        $this->name_ne = '';
        $this->name_ko = '';
        $this->parent_id = null;
        $this->color = '';
        $this->icon = '';
        $this->is_active = true;
    }
}
