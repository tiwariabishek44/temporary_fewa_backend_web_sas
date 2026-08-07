<?php

namespace App\Livewire\Admin\SavingSchemes;

use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\View\View;
use Livewire\Component;

class SavingSchemeCategoryTable extends Component
{
    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'saving_schemes.view'), 403);
    }

    public function delete(int $id): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'saving_schemes.delete'), 403);

        $category = SavingSchemeCategory::query()->find($id);
        if (! $category) {
            return;
        }

        $inUse = SavingScheme::withTrashed()->where('saving_scheme_category_id', $id)->count();
        if ($inUse > 0) {
            session()->flash('saving_schemes_error', __('saving_schemes.category_in_use', ['count' => $inUse]));

            return;
        }

        try {
            $category->delete();
            session()->flash('saving_schemes_status', __('saving_schemes.category_deleted'));
        } catch (\Illuminate\Database\QueryException $e) {
            session()->flash('saving_schemes_error', __('saving_schemes.category_in_use', ['count' => $inUse]));
        }
    }

    public function render(): View
    {
        $admin = auth('admin')->user();

        return view('livewire.admin.saving-schemes.saving-scheme-category-table', [
            'categories' => SavingSchemeCategory::query()->withCount('schemes')->orderBy('position')->get(),
            'canCreate' => PermissionHelper::adminCan($admin, 'saving_schemes.create'),
            'canUpdate' => PermissionHelper::adminCan($admin, 'saving_schemes.update'),
            'canDelete' => PermissionHelper::adminCan($admin, 'saving_schemes.delete'),
        ]);
    }
}
