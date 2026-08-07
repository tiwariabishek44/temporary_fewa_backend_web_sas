<?php

namespace App\Livewire\Admin\Fundraiser;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\FrPayment;
use App\Services\Fundraiser\FundraiserSlipService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class FrPaymentReviewTable extends Component
{
    use InteractsWithToasts;
    use WithPagination;

    public string $search = '';

    public ?string $status = 'pending_review';

    public array $reviewNotes = [];

    protected $paginationTheme = 'tailwind';

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'fundraiser.payments.review'), 403);
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function approve(int $paymentId, FundraiserSlipService $slipService): void
    {
        $payment = $this->paymentQuery()->where('fr_payments.id', $paymentId)->firstOrFail();
        $slipService->approve($payment, auth('admin')->user(), $this->reviewNotes[$paymentId] ?? null);

        unset($this->reviewNotes[$paymentId]);
        $this->toastSuccess(__('Donation payment approved.'));
    }

    public function reject(int $paymentId, FundraiserSlipService $slipService): void
    {
        $payment = $this->paymentQuery()->where('fr_payments.id', $paymentId)->firstOrFail();
        $slipService->reject($payment, auth('admin')->user(), $this->reviewNotes[$paymentId] ?? null);

        $this->toastWarning(__('Donation payment rejected.'));
    }

    public function render(): View
    {
        $payments = $this->paymentQuery()
            ->with(['donation.campaign', 'donation.user', 'submittedBy', 'reviewedBy'])
            ->orderByDesc('submitted_at')
            ->paginate(15);

        return view('livewire.admin.fundraiser.fr-payment-review-table', [
            'payments' => $payments,
            'statuses' => [
                FrPayment::STATUS_PENDING_REVIEW => __('Pending Review'),
                FrPayment::STATUS_SUCCEEDED => __('Approved'),
                FrPayment::STATUS_FAILED => __('Rejected'),
                FrPayment::STATUS_REVERSED => __('Reversed'),
            ],
        ]);
    }

    private function paymentQuery()
    {
        return FrPayment::query()
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($sub): void {
                    $sub->whereHas('donation', function ($nested): void {
                        $nested->where('reference_no', 'like', '%'.$this->search.'%')
                            ->orWhere('donor_name', 'like', '%'.$this->search.'%');
                    });
                });
            })
            ->when($this->status, fn ($query) => $query->where('status', $this->status));
    }
}
