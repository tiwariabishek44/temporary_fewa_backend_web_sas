<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\PressReleaseCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class PressReleaseCategoryTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.press_releases.manage'), 403);
    }

    public function toggleActive(int $categoryId): void
    {
        $category = PressReleaseCategory::query()->findOrFail($categoryId);
        $category->forceFill([
            'is_active' => ! $category->is_active,
        ])->save();

        $this->toastSuccess(__('press_releases.admin.categories.notifications.toggled'));
    }

    public function render(): View
    {
        $categories = PressReleaseCategory::query()
            ->orderBy('order_index')
            ->orderBy('name_en')
            ->paginate(12);

        return view('livewire.admin.cms.press-release-category-table', [
            'categories' => $categories,
        ]);
    }
}
