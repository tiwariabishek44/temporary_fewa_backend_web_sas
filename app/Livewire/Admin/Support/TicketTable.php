<?php

namespace App\Livewire\Admin\Support;

use App\Models\SupportTicket;
use Livewire\Component;
use Livewire\WithPagination;

class TicketTable extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = SupportTicket::STATUS_PENDING_ADMIN;

    protected string $paginationTheme = 'tailwind';

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $tickets = SupportTicket::query()
            ->with(['user', 'assignedAdmin'])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($builder): void {
                    $builder->where('reference', 'like', '%'.$this->search.'%')
                        ->orWhere('subject', 'like', '%'.$this->search.'%')
                        ->orWhereHas('user', function ($userQuery): void {
                            $userQuery->where('name', 'like', '%'.$this->search.'%')
                                ->orWhere('email', 'like', '%'.$this->search.'%');
                        });
                });
            })
            ->when($this->status !== 'all', fn ($query) => $query->where('status', $this->status))
            ->latest('updated_at')
            ->paginate(20);

        $statusLabels = [
            'all' => __('support.filters.all'),
            SupportTicket::STATUS_OPEN => __('support.statuses.'.SupportTicket::STATUS_OPEN),
            SupportTicket::STATUS_PENDING_ADMIN => __('support.statuses.'.SupportTicket::STATUS_PENDING_ADMIN),
            SupportTicket::STATUS_WAITING_MEMBER => __('support.statuses.'.SupportTicket::STATUS_WAITING_MEMBER),
            SupportTicket::STATUS_RESOLVED => __('support.statuses.'.SupportTicket::STATUS_RESOLVED),
            SupportTicket::STATUS_CLOSED => __('support.statuses.'.SupportTicket::STATUS_CLOSED),
        ];

        $statusBadges = [
            SupportTicket::STATUS_OPEN => 'bg-emerald-100 text-emerald-700',
            SupportTicket::STATUS_PENDING_ADMIN => 'bg-amber-100 text-amber-700',
            SupportTicket::STATUS_WAITING_MEMBER => 'bg-sky-100 text-sky-700',
            SupportTicket::STATUS_RESOLVED => 'bg-indigo-100 text-indigo-700',
            SupportTicket::STATUS_CLOSED => 'bg-slate-200 text-slate-700',
        ];

        return view('livewire.admin.support.ticket-table', [
            'tickets' => $tickets,
            'statuses' => $statusLabels,
            'statusBadges' => $statusBadges,
        ])->layout('layouts.dashboard', [
            'title' => __('Support Tickets'),
        ]);
    }
}
