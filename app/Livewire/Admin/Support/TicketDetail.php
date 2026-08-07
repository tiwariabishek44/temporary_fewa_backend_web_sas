<?php

namespace App\Livewire\Admin\Support;

use App\Models\AdminUser;
use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

class TicketDetail extends Component
{
    public SupportTicket $ticket;

    public string $status;

    public string $reply = '';

    public ?int $assignedAdminId = null;

    /**
     * @var array<int,string>
     */
    public array $adminOptions = [];

    public function mount(SupportTicket $supportTicket): void
    {
        $this->ticket = $supportTicket->load([
            'messages' => fn ($query) => $query->orderBy('created_at'),
            'user',
            'assignedAdmin',
        ]);
        $this->status = $this->ticket->status;
        $this->assignedAdminId = $this->ticket->assigned_admin_id;
        $this->adminOptions = AdminUser::query()
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();
    }

    public function updatedStatus(): void
    {
        $this->validate([
            'status' => ['required', Rule::in(['open', 'pending_admin', 'waiting_member', 'resolved', 'closed'])],
        ]);

        $this->ticket->forceFill([
            'status' => $this->status,
        ])->save();

        $this->dispatch('notify', type: 'success', message: __('Ticket status updated.'));
    }

    public function updatedAssignedAdminId(): void
    {
        $this->ticket->forceFill([
            'assigned_admin_id' => $this->assignedAdminId ?: null,
        ])->save();

        $this->dispatch('notify', type: 'success', message: __('Ticket assignment updated.'));
    }

    public function sendReply(SupportTicketService $tickets): void
    {
        $this->validate([
            'reply' => ['required', 'string'],
        ]);

        $admin = Auth::guard('admin')->user();

        if (! $admin) {
            abort(403);
        }

        $tickets->addAdminMessage($this->ticket, $admin, [
            'message' => $this->reply,
        ]);

        $this->ticket->refresh()->load(['messages' => fn ($query) => $query->orderBy('created_at'), 'user', 'assignedAdmin']);
        $this->status = $this->ticket->status;
        $this->reply = '';

        $this->dispatch('notify', type: 'success', message: __('Reply sent to member.'));
    }

    public function render()
    {
        return view('livewire.admin.support.ticket-detail', [
            'ticket' => $this->ticket,
            'adminOptions' => $this->adminOptions,
        ])->layout('layouts.dashboard', [
            'title' => __('Ticket :reference', ['reference' => $this->ticket->reference]),
        ]);
    }
}
