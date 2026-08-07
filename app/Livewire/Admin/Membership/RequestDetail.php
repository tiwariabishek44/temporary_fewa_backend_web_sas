<?php

namespace App\Livewire\Admin\Membership;

use App\Events\MembershipRequestStatusChanged;
use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Services\Membership\MembershipDeprovisioningService;
use App\Services\Membership\MembershipOnboardingService;
use App\Services\Payments\InvoiceService;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

class RequestDetail extends Component
{
    use InteractsWithToasts;

    public MembershipRequest $membershipRequest;

    public string $status;

    public string $paymentStatus;

    public ?string $reviewNotes = null;

    public ?string $needsMoreInfoReason = null;

    public bool $isReapplication = false;

    public int $applicationHistoryCount = 0;

    public ?string $userRegisteredAt = null;

    public bool $paymentRequired = true;

    public bool $paymentsModuleEnabled = true;

    public function mount(MembershipRequest $membershipRequest): void
    {
        $this->membershipRequest = $membershipRequest->load([
            'documents.documentType',
            'membershipType',
            'user.profilePhotoFile',
            'fieldValues.registrationField',
            'paymentSlipFile',
        ]);
        $this->status = $membershipRequest->status;
        $this->paymentStatus = $membershipRequest->payment_status;
        $this->reviewNotes = $membershipRequest->review_notes;
        $this->needsMoreInfoReason = $membershipRequest->needs_more_info_reason;

        $this->paymentsModuleEnabled = Settings::isModuleEnabled('payments');
        $type = $membershipRequest->membershipType;
        $this->paymentRequired = $this->paymentsModuleEnabled && (! $type || $type->requiresPayment());

        // Re-application context
        $user = $membershipRequest->user;
        if ($user) {
            $this->applicationHistoryCount = $user->membershipRequests()->count();
            $this->isReapplication = $this->applicationHistoryCount > 1;
            $this->userRegisteredAt = ($user->registered_at ?? $user->created_at)?->format('Y-m-d');
        }
    }

    public function save(
        MembershipOnboardingService $onboardingService,
        InvoiceService $invoiceService,
        MembershipDeprovisioningService $deprovisioningService,
    ): void {
        $previousStatus = $this->membershipRequest->status;
        $previousPaymentStatus = $this->membershipRequest->payment_status;

        $validated = $this->validate([
            'status' => ['required', Rule::in(['pending_review', 'needs_more_info', 'awaiting_payment', 'approved', 'rejected'])],
            'paymentStatus' => ['required', Rule::in(['pending', 'not_required', 'paid'])],
            'reviewNotes' => ['nullable', 'string', 'max:1000'],
            'needsMoreInfoReason' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['status'] === 'needs_more_info' && empty($validated['needsMoreInfoReason'])) {
            $this->addError('needsMoreInfoReason', __('membership.admin.requests.needs_more_info_required'));

            return;
        }

        if (! in_array($validated['status'], ['awaiting_payment', 'approved'], true) && $validated['paymentStatus'] === 'paid') {
            $this->addError('paymentStatus', __('membership.admin.requests.payment_status_mismatch'));

            return;
        }

        // For free memberships, ensure payment_status stays 'not_required'
        if (! $this->paymentRequired && $validated['paymentStatus'] === 'pending') {
            $validated['paymentStatus'] = 'not_required';
            $this->paymentStatus = 'not_required';
        }

        $data = [
            'status' => $validated['status'],
            'payment_status' => $validated['paymentStatus'],
            'review_notes' => $validated['reviewNotes'],
            'needs_more_info_reason' => $validated['needsMoreInfoReason'],
            'reviewer_id' => auth('admin')->id(),
            'reviewed_at' => now(),
        ];

        if ($validated['status'] === 'awaiting_payment') {
            $data['awaiting_payment_at'] = $this->membershipRequest->awaiting_payment_at ?? now();
        } else {
            $data['awaiting_payment_at'] = null;
        }

        if ($validated['status'] !== $previousStatus) {
            $data['status_changed_at'] = now();
        }

        // Race-safe transition: lock the request row, verify it still holds the
        // status we loaded, then apply the paid-marking + status update inside
        // one transaction. A concurrent approve-while-reject cannot both win —
        // the loser sees the status has already moved and bails, so onboarding
        // and deprovision (below) run only for the winning transition.
        $won = DB::transaction(function () use ($data, $previousStatus, $previousPaymentStatus, $validated, $invoiceService): bool {
            $locked = MembershipRequest::query()
                ->whereKey($this->membershipRequest->getKey())
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->status !== $previousStatus) {
                return false;
            }

            if ($validated['paymentStatus'] === 'paid' && $previousPaymentStatus !== 'paid') {
                $this->markRequestInvoicesPaid($invoiceService);
            }

            $this->membershipRequest->update($data);

            return true;
        });

        if (! $won) {
            // Another admin transitioned this request since the page loaded.
            // Reload the current state and surface it instead of clobbering it.
            $this->membershipRequest->refresh();
            $this->status = $this->membershipRequest->status;
            $this->paymentStatus = $this->membershipRequest->payment_status;
            $this->reviewNotes = $this->membershipRequest->review_notes;
            $this->needsMoreInfoReason = $this->membershipRequest->needs_more_info_reason;
            $this->addError('status', __('membership.admin.requests.concurrent_modification'));

            return;
        }

        $this->membershipRequest->refresh();
        $currentStatus = $this->membershipRequest->status;
        $this->status = $currentStatus;
        $this->paymentStatus = $this->membershipRequest->payment_status;
        $this->reviewNotes = $this->membershipRequest->review_notes;
        $this->needsMoreInfoReason = $this->membershipRequest->needs_more_info_reason;

        if ($previousStatus !== $currentStatus) {
            MembershipRequestStatusChanged::dispatch(
                $this->membershipRequest->fresh(),
                $previousStatus,
                $currentStatus
            );
        }

        $this->maybeOnboardMember($onboardingService);

        // Inverse of onboarding: revoke the membership so /me/profile stops
        // reporting an active member and `canApplyForMembership` unblocks.
        // Idempotent — safe to call when no Member row exists.
        if ($currentStatus === 'rejected') {
            // Void any still-payable (draft/issued) invoices so a rejected
            // request can't be paid and eSewa verify can't force-approve it.
            // InvoiceService::void() is a no-op on already-PAID invoices.
            $freshRequest = $this->membershipRequest->fresh();

            $freshRequest->invoices()
                ->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])
                ->get()
                ->each(fn (Invoice $invoice) => $invoiceService->void(
                    $invoice,
                    __('membership.admin.requests.rejected_invoice_void_reason')
                ));

            $deprovisioningService->handle($freshRequest);
        }

        $this->toastSuccess(__('membership.admin.saved'));
    }

    private function markRequestInvoicesPaid(InvoiceService $invoiceService): void
    {
        // Free memberships have no invoices to mark
        if (! $this->paymentRequired) {
            return;
        }

        $admin = auth('admin')->user();

        $invoices = $this->membershipRequest->invoices()
            ->whereIn('status', [Invoice::STATUS_DRAFT, Invoice::STATUS_ISSUED])
            ->get();

        if ($invoices->isEmpty()) {
            $paidExists = $this->membershipRequest->invoices()->where('status', Invoice::STATUS_PAID)->exists();

            if (! $paidExists) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'paymentStatus' => __('membership.admin.requests.payment_invoice_missing'),
                ]);
            }

            return;
        }

        foreach ($invoices as $invoice) {
            $invoiceService->markAsPaid(
                $invoice,
                $admin,
                __('membership.admin.requests.manual_mark_note')
            );
        }

        $this->membershipRequest->refresh();
    }

    /**
     * The re-filed / uploaded payment-slip File for this request, if any.
     * Authorized for admins with membership.requests.review via the
     * files.private route (PrivateFileDownloadController, payment_slip branch).
     */
    public function getPaymentSlipFileProperty(): ?\App\Models\File
    {
        return $this->membershipRequest->paymentSlipFile;
    }

    /**
     * The applicant's profile-photo File (set on the User), if any. Authorized
     * for reviewers via the files.private route (profile_photo branch, which
     * now allows membership.requests.review).
     */
    public function getApplicantPhotoFileProperty(): ?\App\Models\File
    {
        return $this->membershipRequest->user?->profilePhotoFile;
    }

    public function render(): View
    {
        return view('livewire.admin.membership.request-detail')
            ->layout('layouts.dashboard', [
                'title' => __('membership.admin.request_detail_title', ['id' => $this->membershipRequest->id]),
            ]);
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
