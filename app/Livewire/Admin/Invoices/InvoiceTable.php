<?php

namespace App\Livewire\Admin\Invoices;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Services\Payments\InvoiceService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Component;
use Livewire\WithPagination;

class InvoiceTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public ?string $status = null;

    public ?string $invoiceType = null;

    public ?int $membershipType = null;

    public ?string $issuedFrom = null;

    public ?string $issuedTo = null;

    public ?int $openInvoiceId = null;

    /**
     * @var array<int,string|null>
     */
    public array $manualNotes = [];

    /**
     * @var array<int,string|null>
     */
    public array $voidNotes = [];

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'invoices.view'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'invoiceType', 'membershipType', 'issuedFrom', 'issuedTo'], true)) {
            $this->resetPage();
        }
    }

    public function toggleInvoice(int $invoiceId): void
    {
        $this->openInvoiceId = $this->openInvoiceId === $invoiceId ? null : $invoiceId;
    }

    public function markPaid(int $invoiceId, InvoiceService $invoiceService): void
    {
        $invoice = Invoice::query()->findOrFail($invoiceId);

        if ($invoice->status === Invoice::STATUS_PAID) {
            $this->toastInfo(__('payments.admin.invoice_already_paid'));

            return;
        }

        // A VOID invoice cannot be paid: markAsPaid() correctly no-ops on it, so
        // proceeding would fire a false "marked paid" success toast. Short-circuit
        // with a clear error instead.
        if ($invoice->status === Invoice::STATUS_VOID) {
            $this->toastError(__('payments.admin.cannot_pay_voided_invoice'));

            return;
        }

        $note = $this->manualNotes[$invoiceId] ?? null;

        $invoiceService->markAsPaid($invoice, auth('admin')->user(), $note !== null ? trim((string) $note) : null);

        $this->toastSuccess(__('payments.admin.invoice_marked_paid'));

        $this->manualNotes[$invoiceId] = '';

        if ($invoice->relationLoaded('membershipRequest')) {
            $request = $invoice->membershipRequest;
        } else {
            $request = $invoice->membershipRequest()->first();
        }

        if ($request) {
            $request->forceFill([
                'payment_status' => 'paid',
                'status' => $request->status === 'awaiting_payment' ? 'approved' : $request->status,
                'status_changed_at' => now(),
                'awaiting_payment_at' => null,
            ])->save();
        }
    }

    public function voidInvoice(int $invoiceId, InvoiceService $invoiceService): void
    {
        $invoice = Invoice::query()->findOrFail($invoiceId);

        if ($invoice->status === Invoice::STATUS_PAID) {
            $this->toastError(__('payments.admin.cannot_void_paid_invoice'));

            return;
        }

        $reason = trim((string) ($this->voidNotes[$invoiceId] ?? ''));

        if ($reason === '') {
            $this->addError('voidNotes.'.$invoiceId, __('payments.admin.void_reason_required'));

            return;
        }

        $invoiceService->void($invoice, $reason);

        $this->toastSuccess(__('payments.admin.invoice_voided'));

        $this->voidNotes[$invoiceId] = '';

        if ($invoice->relationLoaded('membershipRequest')) {
            $request = $invoice->membershipRequest;
        } else {
            $request = $invoice->membershipRequest()->first();
        }

        if ($request) {
            $request->forceFill([
                'payment_status' => 'pending',
            ])->save();
        }
    }

    public function render(): View
    {
        $invoices = Invoice::query()
            ->with([
                'membershipRequest.membershipType',
                'membershipRequest.user',
                'member.user',
                'paymentMethod',
            ])
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->where('reference_no', 'like', '%'.$this->search.'%')
                        ->orWhereHas('membershipRequest', function ($nested): void {
                            $nested->where('name', 'like', '%'.$this->search.'%')
                                ->orWhere('email', 'like', '%'.$this->search.'%');
                        })
                        ->orWhereHas('member.user', function ($nested): void {
                            $nested->where('name', 'like', '%'.$this->search.'%')
                                ->orWhere('email', 'like', '%'.$this->search.'%');
                        });
                });
            })
            ->when($this->status, fn ($query) => $query->where('status', $this->status))
            ->when($this->invoiceType, fn ($query) => $query->where('invoice_type', $this->invoiceType))
            ->when($this->membershipType, function ($query): void {
                $query->whereHas('membershipRequest', function ($nested): void {
                    $nested->where('membership_type_id', $this->membershipType);
                });
            })
            ->when($this->issuedFrom, function ($query): void {
                $query->whereDate('issued_at', '>=', Carbon::parse($this->issuedFrom));
            })
            ->when($this->issuedTo, function ($query): void {
                $query->whereDate('issued_at', '<=', Carbon::parse($this->issuedTo));
            })
            ->orderByDesc('issued_at')
            ->paginate(15);

        return view('livewire.admin.invoices.invoice-table', [
            'invoices' => $invoices,
            'statuses' => [
                Invoice::STATUS_DRAFT => __('payments.status.'.Invoice::STATUS_DRAFT),
                Invoice::STATUS_ISSUED => __('payments.status.'.Invoice::STATUS_ISSUED),
                Invoice::STATUS_PAID => __('payments.status.'.Invoice::STATUS_PAID),
                Invoice::STATUS_VOID => __('payments.status.'.Invoice::STATUS_VOID),
            ],
            'invoiceTypes' => [
                'initial' => __('payments.invoice_types.initial'),
                'renewal' => __('payments.invoice_types.renewal'),
            ],
            'membershipTypes' => MembershipType::query()->ordered()->get(),
        ]);
    }
}
