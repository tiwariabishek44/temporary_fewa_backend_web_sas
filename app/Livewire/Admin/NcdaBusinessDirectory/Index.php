<?php

namespace App\Livewire\Admin\NcdaBusinessDirectory;

use App\Models\NcdaBusinessListing;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    /**
     * Default to 'pending' so admins land on a moderation queue first.
     * The five legal values are: pending | active | rejected | unlisted | all.
     */
    public string $statusFilter = 'pending';

    /** @var array<int, string> */
    protected $queryString = ['search', 'statusFilter'];

    public function mount(): void
    {
        if (! PermissionHelper::adminCan(auth('admin')->user(), 'ncda_business_directory.view')) {
            abort(403);
        }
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
        $query = NcdaBusinessListing::query()
            ->with([
                'user:id,name,email',
                'province:id,name_en,name_ne',
                'district:id,province_id,name_en,name_ne',
                'localLevel:id,district_id,name_en,name_ne',
                'category:id,name_en,name_ne',
            ]);

        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }

        if ($this->search !== '') {
            $like = "%{$this->search}%";
            $query->where(function ($q) use ($like) {
                $q->where('business_name', 'like', $like)
                    ->orWhere('phone_primary', 'like', $like);
            });
        }

        // Pending listings sort by submitted_at so the oldest pending bubbles
        // to the top of the queue. Other statuses default to creation order.
        $orderColumn = $this->statusFilter === 'pending' ? 'submitted_at' : 'created_at';

        return view('livewire.admin.ncda-business-directory.index', [
            'listings' => $query->orderByDesc($orderColumn)->paginate(20),
            'pendingCount' => NcdaBusinessListing::pending()->count(),
        ])->layout('layouts.dashboard');
    }
}
