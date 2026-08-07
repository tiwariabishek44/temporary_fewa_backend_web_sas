<?php

namespace App\Livewire\Admin\Activities;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Activity;
use App\Models\ActivityCategory;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class ActivitiesPage extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public ?int $categoryFilter = null;

    public string $search = '';

    /** Publication filter: all | published | draft. */
    public string $statusFilter = 'all';

    /** @var array<int, string> */
    protected $queryString = ['search', 'statusFilter'];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.view')) {
            abort(403);
        }
    }

    public function togglePublished(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.manage')) {
            abort(403);
        }

        $activity = Activity::findOrFail($id);
        $activity->update(['is_published' => ! $activity->is_published]);

        $this->toastSuccess(__('activities.activity_saved'));
    }

    public function delete(int $id): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'activities.manage')) {
            abort(403);
        }

        $activity = Activity::findOrFail($id);
        $activity->delete();

        $this->toastSuccess(__('activities.activity_deleted'));
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        // Activity::query() carries the BelongsToSubOrg global scope, so the
        // list stays sub-org scoped — the filters below only ever narrow it.
        $query = Activity::query()
            ->with(['category', 'banner'])
            ->orderByDesc('id');

        if ($this->categoryFilter) {
            $query->where('activity_category_id', $this->categoryFilter);
        }

        if ($this->statusFilter === 'published') {
            $query->where('is_published', true);
        } elseif ($this->statusFilter === 'draft') {
            $query->where('is_published', false);
        }

        if ($this->search !== '') {
            $like = '%'.$this->search.'%';
            $query->where(function ($q) use ($like): void {
                $q->where('title_en', 'like', $like)
                    ->orWhere('title_ne', 'like', $like);
            });
        }

        $activities = $query->paginate(20);

        $categories = ActivityCategory::query()
            ->active()
            ->ordered()
            ->get();

        return view('livewire.admin.activities.activities-page', [
            'activities' => $activities,
            'categories' => $categories,
        ]);
    }
}
