<?php

namespace App\Livewire\User\Invoices;

use App\Models\Invoice;
use App\Support\Payments\MemberInvoiceState;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The member's own invoice list.
 *
 * Rendered TWO ways:
 *   1. as a full page at /dashboard/invoices (routed in tenant-web.php), and
 *   2. nested inside App\Livewire\User\Dashboard\DashboardTabs (Payments tab).
 *
 * The #[Layout] attribute is REQUIRED for (1): without it Livewire falls back to
 * its default `components.layouts.app` view, which this app does not ship, so
 * the route dies with a MissingLayoutException (HTTP 500). It is harmless for
 * (2) — Livewire only reads the layout of the PARENT-MOST component of a page
 * render (SupportPageComponents wraps the lookup in once()), so the nested copy
 * never re-wraps the Payments tab in a second <html> document.
 *
 * layouts.you is the /you app shell (public navbar + the public 5-tab bottom
 * bar, no site footer) — see App\Support\Members\MemberShell.
 *
 * FILTERING: a TAB BAR, defaulting to "Issued". A member opens this page to deal
 * with what they owe, so the actionable set is what they land on. The tab set is
 * derived from the real Invoice::STATUS_* constants via
 * MemberInvoiceState::memberFacingInvoiceStatuses() (draft subtracted — see that
 * method), so a new invoice status becomes a tab without touching this class.
 *
 * The per-row payment CTA is decided by MemberInvoiceState, NOT by
 * `status === 'issued'` — see that class for why.
 */
#[Layout('layouts.you')]
class Index extends Component
{
    use WithPagination;

    /** The pseudo-tab that clears the status filter. */
    public const TAB_ALL = 'all';

    protected string $paginationTheme = 'tailwind';

    /**
     * The active tab. Defaults to the actionable/unpaid state.
     */
    public string $status = Invoice::STATUS_ISSUED;

    public function mount(): void
    {
        // A hand-edited/legacy ?status= must not leave the strip with no active
        // tab (and must never reach the WHERE clause unvalidated).
        if (! in_array($this->status, $this->tabKeys(), true)) {
            $this->status = Invoice::STATUS_ISSUED;
        }
    }

    /**
     * Tab click. Whitelisted against the derived tab set — `status` lands in a
     * WHERE clause, so it never takes an unvalidated value from the wire.
     */
    public function selectStatus(string $status): void
    {
        if (! in_array($status, $this->tabKeys(), true)) {
            return;
        }

        $this->status = $status;
        $this->resetPage();
    }

    /** Kept for the legacy wire:model entry point (and for any nested caller). */
    public function updatedStatus(): void
    {
        if (! in_array($this->status, $this->tabKeys(), true)) {
            $this->status = Invoice::STATUS_ISSUED;
        }

        $this->resetPage();
    }

    public function render()
    {
        return view('livewire.user.invoices.index', [
            'invoices' => $this->paginatedInvoices(),
            'tabs' => $this->tabs(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function tabKeys(): array
    {
        return [...MemberInvoiceState::memberFacingInvoiceStatuses(), self::TAB_ALL];
    }

    /**
     * The tab strip: every member-facing Invoice::STATUS_* plus an "All" pseudo-tab,
     * each with a count. The counts are one grouped COUNT(*) over the member's own
     * invoices — cheap enough to always show.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    private function tabs(): array
    {
        $counts = $this->ownedInvoices()
            ->toBase()
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $tabs = [];

        foreach (MemberInvoiceState::memberFacingInvoiceStatuses() as $status) {
            $tabs[] = [
                'key' => $status,
                'label' => __('member_dashboard.invoices.filter.'.$status),
                'count' => (int) ($counts[$status] ?? 0),
            ];
        }

        $tabs[] = [
            'key' => self::TAB_ALL,
            'label' => __('member_dashboard.invoices.filter.all'),
            'count' => (int) $counts->sum(),
        ];

        return $tabs;
    }

    /**
     * Every invoice this user may see — and ONLY those.
     *
     * Ownership resolves through EITHER the membership request (applicants, who
     * have no Member row yet) OR the member row (renewal + imported invoices),
     * exactly as Show::mount() does.
     *
     * Drafts are excluded fleet-wide here: RenewalService pre-creates the next
     * term's invoice as `draft` and an admin/scheduler flips it to `issued`, so a
     * draft is an invoice the organization has NOT issued. It is not a tab and it
     * is not in "All" — the counts and the rows agree.
     */
    private function ownedInvoices(): Builder
    {
        $user = Auth::user();

        abort_unless($user, 403);

        return Invoice::query()
            ->where(function ($builder) use ($user): void {
                $builder->whereHas('member', fn ($relation) => $relation->where('user_id', $user->id))
                    ->orWhereHas('membershipRequest', fn ($relation) => $relation->where('user_id', $user->id));
            })
            ->where('status', '!=', Invoice::STATUS_DRAFT);
    }

    private function paginatedInvoices()
    {
        $query = $this->ownedInvoices()
            ->with([
                'paymentMethod',
                'payments',
                'membershipRequest',
                'member.user',
            ])
            ->latest('issued_at')
            ->latest('id');

        if ($this->status !== self::TAB_ALL) {
            $query->where('status', $this->status);
        }

        return $query->paginate(10)->through(function (Invoice $invoice): array {
            $latestPayment = MemberInvoiceState::latestPayment($invoice);
            $state = MemberInvoiceState::for($invoice);

            return [
                'id' => $invoice->id,
                'reference' => $invoice->reference_no,
                'status' => $invoice->status,
                // The member-facing state + CTA. The row NEVER decides these from
                // invoice.status alone — that is the bug this rework closes.
                'state' => $state,
                'cta' => MemberInvoiceState::cta($state),
                'amount' => (float) $invoice->amount_npr,
                'issued_at' => $invoice->issued_at?->format('Y-m-d'),
                'due_at' => $invoice->due_at?->format('Y-m-d'),
                // Only an invoice the member still has to act on can be overdue —
                // a slip already under review is the ORG's move, not theirs, so it
                // is never flagged red for being late.
                'is_overdue' => $state === MemberInvoiceState::NOT_SUBMITTED
                    && $invoice->due_at !== null
                    && $invoice->due_at->isPast(),
                'payment_method' => $invoice->paymentMethod?->name_en,
                'submitted_at' => $latestPayment?->submitted_at?->format('Y-m-d'),
                'reviewed_at' => $latestPayment?->reviewed_at?->format('Y-m-d'),
                'review_notes' => $latestPayment?->review_notes,
                'marked_paid_at' => $invoice->marked_paid_at?->format('Y-m-d'),
                'paid_at' => $invoice->paid_at?->format('Y-m-d'),
                'voided_reason' => $invoice->voided_reason,
            ];
        });
    }
}
