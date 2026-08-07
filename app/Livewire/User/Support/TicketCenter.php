<?php

namespace App\Livewire\User\Support;

use App\Models\SupportTicket;
use App\Services\Support\SupportTicketService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Member self-service support ticket centre — a sub-page of the /you app shell.
 *
 * The #[Layout] attribute is REQUIRED: this is a full-page Livewire component
 * (routed directly in tenant-web.php), and without it Livewire falls back to its
 * default `components.layouts.app` view, which this app does not ship — the page
 * then dies with a MissingLayoutException (HTTP 500). layouts.you is the shell
 * (public navbar + public 5-tab bottom bar, no footer); see MemberShell.
 */
#[Layout('layouts.you')]
class TicketCenter extends Component
{
    use WithPagination;

    protected string $paginationTheme = 'tailwind';

    /**
     * The currently selected ticket. #[Locked] so the browser cannot rewrite it
     * directly via $wire.set — it is only ever set server-side (mount(),
     * createTicket(), and selectTicket() AFTER an ownership check). Every action
     * that resolves the ticket from it ALSO re-scopes by user_id, so a Locked
     * bypass could still not reach another member's ticket.
     */
    #[Locked]
    public ?int $selectedTicketId = null;

    public array $messages = [];

    public string $newSubject = '';

    public string $newMessage = '';

    public string $newCategory = 'general';

    public string $replyMessage = '';

    protected SupportTicketService $ticketsService;

    protected array $statusBadges = [
        'open' => 'bg-emerald-100 text-emerald-700',
        'pending_admin' => 'bg-amber-100 text-amber-700',
        'waiting_member' => 'bg-sky-100 text-sky-700',
        'resolved' => 'bg-indigo-100 text-indigo-700',
        'closed' => 'bg-slate-200 text-slate-700',
    ];

    public function boot(SupportTicketService $ticketsService): void
    {
        $this->ticketsService = $ticketsService;
    }

    public function mount(): void
    {
        $firstTicket = $this->ticketQuery()->first();

        if ($firstTicket) {
            $this->selectedTicketId = $firstTicket->id;
            $this->loadMessages();
        }
    }

    public function selectTicket(int $ticketId): void
    {
        // Ownership gate: only adopt the id if the ticket belongs to the acting
        // user. Without this a member could select (and, before sendReply() was
        // owner-scoped, reply to) another user's ticket by id.
        $owns = SupportTicket::query()
            ->whereKey($ticketId)
            ->where('user_id', Auth::id())
            ->exists();

        if (! $owns) {
            return;
        }

        $this->selectedTicketId = $ticketId;
        $this->loadMessages();
    }

    public function createTicket(): void
    {
        $data = $this->validate([
            'newSubject' => ['required', 'string', 'max:190'],
            'newMessage' => ['required', 'string'],
            'newCategory' => ['required', Rule::in(['general', 'billing', 'technical'])],
        ]);

        $ticket = $this->ticketsService->createTicket(Auth::user(), [
            'subject' => $data['newSubject'],
            'message' => $data['newMessage'],
            'category' => $data['newCategory'],
        ]);

        $this->reset(['newSubject', 'newMessage', 'newCategory']);

        $this->resetPage();
        $this->selectedTicketId = $ticket->id;
        $this->loadMessages();

        $this->dispatch('notify', type: 'success', message: __('support.messages.ticket_created'));
    }

    public function sendReply(): void
    {
        if (! $this->selectedTicketId) {
            return;
        }

        $this->validate([
            'replyMessage' => ['required', 'string'],
        ]);

        // Resolve ONLY through an owner-scoped query — $selectedTicketId is
        // attacker-controllable in principle (a Locked bypass / crafted request),
        // so the reply target must be re-proven to belong to the acting user
        // here rather than trusting the property. A foreign/unknown id 404s.
        $ticket = SupportTicket::query()
            ->where('user_id', Auth::id())
            ->findOrFail($this->selectedTicketId);

        $this->ticketsService->addUserMessage($ticket, Auth::user(), [
            'message' => $this->replyMessage,
        ]);

        $this->replyMessage = '';

        $this->loadMessages();

        $this->dispatch('notify', type: 'success', message: __('support.messages.reply_sent'));
    }

    public function render()
    {
        return view('livewire.user.support.ticket-center', [
            'tickets' => $this->paginatedTickets(),
            'messages' => $this->messages,
            'selectedTicketId' => $this->selectedTicketId,
        ]);
    }

    protected function paginatedTickets()
    {
        abort_unless(Auth::check(), 403);

        return $this->ticketQuery()
            ->paginate(10)
            ->through(function (SupportTicket $ticket) {
                $status = $ticket->status;
                $updatedAt = $ticket->updated_at ?? $ticket->created_at ?? Carbon::now();

                return [
                    'id' => $ticket->id,
                    'reference' => $ticket->reference,
                    'subject' => $ticket->subject,
                    'status' => $status,
                    'status_label' => __('support.statuses.'.$status),
                    'status_class' => $this->statusBadges[$status] ?? 'bg-slate-200 text-slate-700',
                    'updated_at' => $updatedAt?->format('Y-m-d H:i'),
                    'updated_human' => $updatedAt?->diffForHumans(),
                ];
            });
    }

    protected function ticketQuery()
    {
        return SupportTicket::query()
            ->where('user_id', Auth::id())
            ->latest('updated_at');
    }

    private function loadMessages(): void
    {
        if (! $this->selectedTicketId) {
            $this->messages = [];

            return;
        }

        $ticket = SupportTicket::query()
            ->where('id', $this->selectedTicketId)
            ->where('user_id', Auth::id())
            ->with(['messages' => fn ($query) => $query->orderBy('created_at')])
            ->first();

        if (! $ticket) {
            $this->messages = [];

            return;
        }

        $this->messages = $ticket->messages->map(fn ($message) => [
            'id' => $message->id,
            'sender_type' => $message->sender_type,
            'sender_label' => $message->sender_type === 'user' ? __('support.messages.you') : __('support.messages.support'),
            'body' => $message->body,
            'sent_at' => optional($message->created_at)->format('Y-m-d H:i'),
            'sent_human' => optional($message->created_at)->diffForHumans(),
            'attachment_file_id' => $message->attachment_file_id,
        ])->all();
    }
}
