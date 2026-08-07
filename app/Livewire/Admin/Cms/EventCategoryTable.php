<?php

namespace App\Livewire\Admin\Cms;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\EventCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;

class EventCategoryTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public string $status = 'all';

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.events.manage'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function toggleActive(int $categoryId): void
    {
        $category = EventCategory::query()->findOrFail($categoryId);
        $category->forceFill([
            'is_active' => ! $category->is_active,
        ])->save();

        $this->toastSuccess(__('events.admin.categories.notifications.toggled'));
    }

    public function render(): View
    {
        $categories = EventCategory::query()
            ->when($this->search !== '', function (Builder $query): void {
                $like = '%'.$this->search.'%';

                $query->where(function (Builder $builder) use ($like): void {
                    $builder
                        ->where('name_en', 'like', $like)
                        ->orWhere('name_ne', 'like', $like)
                        ->orWhere('slug', 'like', $like);
                });
            })
            ->when($this->status === 'active', fn (Builder $query): Builder => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn (Builder $query): Builder => $query->where('is_active', false))
            ->orderBy('order_index')
            ->orderBy('name_en')
            ->paginate(12);

        return view('livewire.admin.cms.event-category-table', [
            'categories' => $categories,
        ]);
    }
}
