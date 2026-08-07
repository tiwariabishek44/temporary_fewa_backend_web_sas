<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\NewsCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class NewsCategoryTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.news.manage'), 403);
    }

    public function toggleActive(int $categoryId): void
    {
        $category = NewsCategory::query()->findOrFail($categoryId);
        $category->forceFill([
            'is_active' => ! $category->is_active,
        ])->save();

        $this->toastSuccess(__('news.admin.categories.notifications.toggled'));
    }

    public function render(): View
    {
        $categories = NewsCategory::query()
            ->orderBy('order_index')
            ->orderBy('name_en')
            ->paginate(12);

        return view('livewire.admin.cms.news-category-table', [
            'categories' => $categories,
        ]);
    }
}
