<?php

namespace App\Livewire\Admin\Membership;

use App\Models\MembershipRequest;
use App\Models\MembershipType;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class RequestTable extends Component
{
    use WithPagination;

    public string $search = '';

    public ?string $status = null;

    public ?int $membershipType = null;

    protected $paginationTheme = 'tailwind';

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'membershipType'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $requests = MembershipRequest::query()
            ->with(['membershipType'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('name', 'like', '%'.$this->search.'%')
                        ->orWhere('email', 'like', '%'.$this->search.'%')
                        ->orWhere('phone', 'like', '%'.$this->search.'%');
                });
            })
            ->when($this->status, fn ($query) => $query->where('status', $this->status))
            ->when($this->membershipType, fn ($query) => $query->where('membership_type_id', $this->membershipType))
            ->orderByDesc('submitted_at')
            ->paginate(10);

        return view('livewire.admin.membership.request-table', [
            'requests' => $requests,
            'statuses' => [
                'pending_review' => __('membership.status.pending_review'),
                'needs_more_info' => __('membership.status.needs_more_info'),
                'awaiting_payment' => __('membership.status.awaiting_payment'),
                'approved' => __('membership.status.approved'),
                'rejected' => __('membership.status.rejected'),
            ],
            'membershipTypes' => MembershipType::query()->where('is_active', true)->orderBy('name_en')->get(),
        ]);
    }
}
