<?php

namespace App\Livewire\Admin\BusinessDirectory;

use App\Models\BusinessCategory;
use App\Services\BusinessDirectory\SlugGenerator;
use App\Services\Medicines\Exceptions\SystemCategoryException;
use App\Services\Medicines\TradeCategoryService;
use App\Support\Permissions\PermissionHelper;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Tenant admin page for the Categories tab on /admin/business-directory.
 *
 * One Livewire page hosts both the table and the create/edit modal so
 * admins never leave the URL — mirrors the existing FieldsConfig pattern
 * for reference data on a single screen. Slugs are auto-generated from
 * name_en via the existing SlugGenerator (shared with listing slugs).
 *
 * Authorization is split:
 *   - `business_directory.categories.view`   → page-level read
 *   - `business_directory.categories.manage` → openCreate/openEdit/save/delete/toggleActive
 */
class CategoriesIndex extends Component
{
    use WithPagination;

    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public string $name_en = '';

    public string $name_ne = '';

    // Layer B/C (dynamic i18n): the KO slot for the category name. Rendered/
    // validated only when 'ko' is an ACTIVE registry language
    // (Settings::supportedLocales()); persists into the canonical `name` JSON
    // column and surfaces via the `name_ko` generated column. KO is optional.
    public ?string $name_ko = null;

    public bool $koActive = false;

    public bool $is_active = true;

    /** @var array<int, string> */
    protected $queryString = ['search'];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.categories.view')) {
            abort(403);
        }

        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openCreate(): void
    {
        $this->authorizeManage();
        $this->resetForm();
        $this->showForm = true;
    }

    public function openEdit(int $id): void
    {
        $this->authorizeManage();
        $category = BusinessCategory::query()->findOrFail($id);
        $this->editingId = $category->id;
        $this->name_en = $category->name_en;
        $this->name_ne = $category->name_ne;
        $this->name_ko = $category->name_ko;
        $this->is_active = $category->is_active;
        $this->showForm = true;
    }

    public function closeForm(): void
    {
        $this->resetForm();
    }

    public function save(): void
    {
        $this->authorizeManage();

        $rules = [
            'name_en' => ['required', 'string', 'max:120'],
            'name_ne' => ['required', 'string', 'max:120'],
            'is_active' => ['boolean'],
        ];

        // KO is always optional; validated only when the language is active.
        if ($this->koActive) {
            $rules['name_ko'] = ['nullable', 'string', 'max:120'];
        }

        $this->validate($rules);

        $category = $this->editingId
            ? BusinessCategory::query()->findOrFail($this->editingId)
            : new BusinessCategory;

        // Medicine Catalog v2 §6.1 — a FIXED trade role's slug is FROZEN: every
        // capability/moderation/communication matrix is keyed by it, so re-slugging
        // one on a display rename revokes every capability of every business in
        // that role. Renaming stays allowed; the slug simply does not follow.
        //
        // The model's saving hook is the real guard (it covers every call site);
        // this keeps the intent visible here and avoids relying on a silent revert.
        $slug = $category->isSystem()
            ? $category->slug
            : SlugGenerator::generate($this->name_en, $this->editingId);

        // Layer B (dynamic i18n): write the canonical `name` JSON map (both
        // `en` and `ne` are DB-NOT-NULL for this table). The `name_*` columns
        // are STORED generated (read-only). KO is collected only when active;
        // otherwise the existing KO value is preserved.
        $nameKo = $this->koActive ? ($this->name_ko ?: null) : ($category->translations('name')['ko'] ?? null);

        $category->fill([
            'name' => ['en' => $this->name_en, 'ne' => $this->name_ne, 'ko' => $nameKo],
            'slug' => $slug,
            'is_active' => $this->is_active,
        ])->save();

        session()->flash('ok', __('business_directory.admin.categories_saved_ok'));
        $this->resetForm();
    }

    public function toggleActive(int $id): void
    {
        $this->authorizeManage();
        $category = BusinessCategory::query()->findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);
    }

    /**
     * Medicine Catalog v2 §6.1 — deletion routes through TradeCategoryService.
     *
     * BEHAVIOUR IS UNCHANGED FOR THIS (generic, multi-tenant) DIRECTORY. Trade
     * roles are seeded only for tenants running the `medicines` module, which is
     * `only_tenants: ['ncda']` — and NCDA runs the FORK, not this directory. So
     * on every tenant that reaches this method there are no `is_system` rows and
     * no `others` fallback, the service throws exactly where this method used to
     * return early, and the same message is shown.
     *
     * The guard is wired here anyway so the two forks do not silently diverge: if
     * trade roles are ever enabled on the generic directory, deletion is already
     * safe rather than newly broken.
     */
    public function delete(int $id): void
    {
        $this->authorizeManage();
        $category = BusinessCategory::query()->findOrFail($id);

        $count = $category->listings()->count();

        try {
            $reassigned = app(TradeCategoryService::class)
                ->delete($category, 'business_listings');
        } catch (SystemCategoryException $e) {
            session()->flash(
                'error',
                $category->isSystem()
                    ? __('business_directory.admin.categories_delete_system_blocked')
                    : __('business_directory.admin.categories_delete_blocked', ['count' => $count])
            );

            return;
        }

        session()->flash('ok', $reassigned > 0
            ? __('business_directory.admin.categories_deleted_reassigned_ok', ['count' => $reassigned])
            : __('business_directory.admin.categories_deleted_ok'));
    }

    public function render(): View
    {
        $query = BusinessCategory::query()->orderBy('name_en');

        if ($this->search !== '') {
            $like = '%'.$this->search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('name_en', 'like', $like)
                    ->orWhere('name_ne', 'like', $like)
                    ->orWhere('slug', 'like', $like);
            });
        }

        return view('livewire.admin.business-directory.categories-index', [
            'categories' => $query->paginate(20),
        ])->layout('layouts.dashboard');
    }

    private function authorizeManage(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'business_directory.categories.manage')) {
            abort(403);
        }
    }

    private function resetForm(): void
    {
        $this->showForm = false;
        $this->editingId = null;
        $this->name_en = '';
        $this->name_ne = '';
        $this->name_ko = null;
        $this->is_active = true;
        $this->resetErrorBag();
    }
}
