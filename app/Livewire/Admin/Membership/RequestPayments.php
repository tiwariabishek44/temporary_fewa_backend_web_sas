<?php

namespace App\Livewire\Admin\Membership;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Payments\InvoiceService;
use App\Services\Payments\ManualSlipService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Component;

class RequestPayments extends Component
{
    use InteractsWithToasts;

    public MembershipRequest $membershipRequest;

    public string $amount = '';

    public ?string $dueDate = null;

    public ?string $notes = null;

    /**
     * @var array<int, string|null>
     */
    public array $reviewNotes = [];

    protected bool $toastResetOnSuccess = true;

    protected array $toastResetProperties = ['amount', 'dueDate', 'notes'];

    public bool $paymentRequired = true;

    public function mount(MembershipRequest $membershipRequest): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.requests.review'), 403);
        $this->membershipRequest = $membershipRequest->load(['invoices.payments', 'membershipType']);

        $type = $this->membershipRequest->membershipType;
        $this->paymentRequired = ! $type || $type->requiresPayment();
    }

    public function createInvoice(InvoiceService $invoiceService): void
    {
        if (! $this->paymentRequired) {
            $this->toastInfo(__('Payment is not required for this membership type.'));

            return;
        }

        $validated = $this->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'dueDate' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($this->membershipRequest->invoices()->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])->exists()) {
            $this->toastWarning(__('An invoice already exists for this request.'));

            return;
        }

        $paymentMethod = PaymentMethod::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->first();

        if (! $paymentMethod) {
            $this->toastError(__('No active payment method is available.'));

            return;
        }

        $dueAt = $validated['dueDate'] ? Carbon::parse($validated['dueDate']) : null;

        $requestSnapshot = $this->membershipRequest->fresh(['user.member']);
        $memberId = optional($requestSnapshot->user?->member)->id;

        $invoice = $invoiceService->issueForRequest(
            $requestSnapshot,
            $paymentMethod,
            (float) $validated['amount'],
            $dueAt,
            $validated['notes'],
            memberId: $memberId,
            membershipTermId: null,
            invoiceType: 'initial',
            issuedBy: auth('admin')->id()
        );

        $this->membershipRequest->forceFill([
            'payment_status' => 'pending',
            'status' => 'awaiting_payment',
            'awaiting_payment_at' => $this->membershipRequest->awaiting_payment_at ?? now(),
            'status_changed_at' => $this->membershipRequest->status === 'awaiting_payment'
                ? $this->membershipRequest->status_changed_at
                : now(),
        ])->save();

        $this->reset(['amount', 'dueDate', 'notes']);
        $this->membershipRequest->refresh();

        $this->toastSuccess(__('Invoice created successfully.'));
    }

    public function approvePayment(int $paymentId, ManualSlipService $manualSlipService, MembershipOnboardingService $onboardingService): void
    {
        $payment = $this->paymentForRequest($paymentId);

        $manualSlipService->approve($payment, auth('admin')->user(), $this->reviewNotes[$paymentId] ?? null);

        if ($payment->fresh()->invoice->status === Invoice::STATUS_PAID) {
            $this->membershipRequest->forceFill([
                'payment_status' => 'paid',
                'status' => 'approved',
                'status_changed_at' => now(),
                'awaiting_payment_at' => null,
            ])->save();
        }

        $this->toastSuccess(__('Payment approved.'));
        $this->membershipRequest->refresh();

        $this->maybeOnboardMember($onboardingService);
    }

    public function rejectPayment(int $paymentId, ManualSlipService $manualSlipService): void
    {
        $payment = $this->paymentForRequest($paymentId);

        $manualSlipService->reject($payment, auth('admin')->user(), $this->reviewNotes[$paymentId] ?? null);

        $this->toastInfo(__('Payment marked as failed.'));
        $this->membershipRequest->refresh();
    }

    public function render(): View
    {
        $request = $this->membershipRequest->fresh([
            'invoices.paymentMethod',
            'invoices.markedPaidBy',
            'invoices.payments.submittedBy',
            'invoices.payments.reviewedBy',
        ]);

        $invoice = $request->invoices->sortByDesc('created_at')->first();
        $payments = $invoice?->payments->sortByDesc('submitted_at') ?? collect();

        return view('livewire.admin.membership.request-payments', [
            'invoice' => $invoice,
            'payments' => $payments,
        ]);
    }

    private function paymentForRequest(int $paymentId): Payment
    {
        return Payment::query()
            ->where('id', $paymentId)
            ->whereHas('invoice', fn ($query) => $query->where('membership_request_id', $this->membershipRequest->id))
            ->firstOrFail();
    }

    private function maybeOnboardMember(MembershipOnboardingService $onboardingService): void
    {
        $membership = $onboardingService->handle(
            $this->membershipRequest->fresh(),
            auth('admin')->user()
        );

        if ($membership && $membership->wasRecentlyCreated) {
            $this->toastSuccess(__('membership.admin.onboarding_success'));
        }
    }
}
