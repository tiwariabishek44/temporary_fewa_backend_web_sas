<?php

namespace App\Livewire\Admin\Availability;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AvailabilityNetwork;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class AvailabilityNetworksPage extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    /** Status filter: all | draft | published | closed (mirrors AvailabilityNetwork::STATUSES). */
    public string $statusFilter = 'all';

    /** @var array<int, string> */
    protected $queryString = ['search', 'statusFilter'];

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.view')) {
            abort(403);
        }
    }

    public function togglePublish(int $id): void
    {
        $this->guardManage();

        $network = AvailabilityNetwork::findOrFail($id);
        $network->status = $network->status === 'published' ? 'draft' : 'published';
        $network->save();

        $this->toastSuccess(__('availability.status_updated'));
    }

    public function delete(int $id): void
    {
        $this->guardManage();

        AvailabilityNetwork::findOrFail($id)->delete();

        $this->toastSuccess(__('availability.network_deleted'));
    }

    public function duplicate(int $id): void
    {
        $this->guardManage();

        $source = AvailabilityNetwork::with('fields')->findOrFail($id);

        $copy = $source->replicate(['created_at', 'updated_at', 'deleted_at']);
        $copy->slug = AvailabilityNetwork::uniqueSlug($source->title_en.' copy');
        $copy->title_en = $source->title_en.' (copy)';
        $copy->status = 'draft';
        $copy->created_by = auth('admin')->id();
        $copy->save();

        foreach ($source->fields as $field) {
            $newField = $field->replicate(['created_at', 'updated_at']);
            $newField->network_id = $copy->id;
            $newField->save();
        }

        $this->toastSuccess(__('availability.network_duplicated'));
    }

    private function guardManage(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'availability.manage')) {
            abort(403);
        }
    }

    public function render(): View
    {
        $query = AvailabilityNetwork::query()
            ->withCount([
                'submissions as pending_count' => fn ($q) => $q->where('status', 'pending'),
                'submissions as approved_count' => fn ($q) => $q->where('status', 'approved'),
            ]);

        if (in_array($this->statusFilter, AvailabilityNetwork::STATUSES, true)) {
            $query->where('status', $this->statusFilter);
        }

        if ($this->search !== '') {
            $like = '%'.$this->search.'%';
            $query->where(function ($q) use ($like) {
                $q->where('title_en', 'like', $like)
                    ->orWhere('title_ne', 'like', $like)
                    ->orWhere('slug', 'like', $like);
            });
        }

        return view('livewire.admin.availability.availability-networks-page', [
            'networks' => $query->orderByDesc('id')->paginate(20),
        ])->layout('layouts.dashboard');
    }
}
