<?php

namespace App\Livewire\Admin\Recall;

use App\Models\RecallNotice;
use App\Support\Permissions\PermissionHelper;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $filterStatus = 'all';
    public string $search = '';

    public function mount(): void
    {
        abort_unless(
            PermissionHelper::adminCan(auth('admin')->user(), 'recall.notices.view'),
            403
        );
    }

    public function updatingFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $query = RecallNotice::query()
            ->with('items')
            ->withCount('reports')
            ->latest('id');

        if ($this->filterStatus !== 'all') {
            $query->where('status', $this->filterStatus);
        }
        if ($this->search !== '') {
            $query->where('title_en', 'like', "%{$this->search}%");
        }

        return view('livewire.admin.recall.index', [
            'recalls' => $query->paginate(25),
        ])->layout('layouts.dashboard', ['title' => __('recall.title')]);
    }
}
