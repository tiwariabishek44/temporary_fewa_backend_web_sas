<?php

namespace App\Livewire\Admin\Payments;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Payments\ManualSlipService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class PaymentReviewTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public ?string $status = 'pending_review';

    public ?string $method = null;

    public array $reviewNotes = [];

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'payments.review'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status', 'method'], true)) {
            $this->resetPage();
        }
    }

    public function approve(int $paymentId, ManualSlipService $manualSlipService, MembershipOnboardingService $onboardingService): void
    {
        $payment = $this->paymentQuery()->where('payments.id', $paymentId)->firstOrFail();
        $manualSlipService->approve($payment, auth('admin')->user(), $this->reviewNotes[$paymentId] ?? null);

        $payment->refresh();
        $invoice = $payment->invoice()->with('membershipRequest')->first();

        if ($invoice && $invoice->status === Invoice::STATUS_PAID && $invoice->membershipRequest) {
            $invoice->membershipRequest->forceFill([
                'payment_status' => 'paid',
                'status' => 'approved',
                'status_changed_at' => now(),
                'awaiting_payment_at' => null,
            ])->save();

            $onboardingService->handle(
                $invoice->membershipRequest->fresh(),
                auth('admin')->user()
            );
        }

        unset($this->reviewNotes[$paymentId]);

        $this->toastSuccess(__('Payment approved.'));
    }

    public function reject(int $paymentId, ManualSlipService $manualSlipService): void
    {
        $payment = $this->paymentQuery()->where('payments.id', $paymentId)->firstOrFail();
        $manualSlipService->reject($payment, auth('admin')->user(), $this->reviewNotes[$paymentId] ?? null);

        $this->toastWarning(__('Payment marked as failed.'));
    }

    public function render(): View
    {
        $payments = $this->paymentQuery()
            ->with(['invoice.membershipRequest', 'invoice.member.user', 'submittedBy', 'reviewedBy'])
            ->orderByDesc('submitted_at')
            ->paginate(15);

        return view('livewire.admin.payments.payment-review-table', [
            'payments' => $payments,
            'statuses' => [
                Payment::STATUS_PENDING_REVIEW => __('payments.status.'.Payment::STATUS_PENDING_REVIEW),
                Payment::STATUS_SUCCEEDED => __('payments.status.'.Payment::STATUS_SUCCEEDED),
                Payment::STATUS_FAILED => __('payments.status.'.Payment::STATUS_FAILED),
                Payment::STATUS_REVERSED => __('payments.status.'.Payment::STATUS_REVERSED),
            ],
        ]);
    }

    private function paymentQuery()
    {
        return Payment::query()
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->whereHas('invoice', function ($nested): void {
                        $nested->where('reference_no', 'like', '%'.$this->search.'%');
                    })->orWhereHas('submittedBy', function ($nested): void {
                        $nested->where('name', 'like', '%'.$this->search.'%')
                            ->orWhere('email', 'like', '%'.$this->search.'%');
                    });
                });
            })
            ->when($this->status, fn ($query) => $query->where('status', $this->status))
            ->when($this->method, fn ($query) => $query->where('method', $this->method));
    }
}
