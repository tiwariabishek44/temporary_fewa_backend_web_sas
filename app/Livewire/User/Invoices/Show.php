<?php

namespace App\Livewire\User\Invoices;

use App\Models\File;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethodAccount;
use App\Services\Payments\ManualSlipService;
use App\Support\Payments\MemberInvoiceState;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * A single invoice + its manual-slip payment flow (/dashboard/invoices/{invoice}).
 *
 * The #[Layout] attribute is REQUIRED: this is a full-page Livewire component
 * (routed directly in tenant-web.php), and without it Livewire falls back to its
 * default `components.layouts.app` view, which this app does not ship — the page
 * then dies with a MissingLayoutException (HTTP 500).
 *
 * layouts.you is the /you app shell (public navbar + the public 5-tab bottom
 * bar, no site footer). This page is the one shell sub-page with no shortcut
 * tile of its own — it is reached from the Invoices list — so it is listed in
 * MemberShell::EXTRA_SUB_ROUTES.
 *
 * STATE-AWARE PAYMENT PANEL: what this page offers is decided by
 * App\Support\Payments\MemberInvoiceState — the SAME class the list rows use, so
 * the list and the detail page can never contradict each other. In particular,
 * an invoice whose slip is already `pending_review` shows a waiting state and NO
 * upload form; previously the page offered "Submit payment" to a member who had
 * already paid, and a second submit was rejected with a raw ValidationException
 * from ManualSlipService.
 */
#[Layout('layouts.you')]
class Show extends Component
{
    use WithFileUploads;

    public Invoice $invoice;

    public ?int $selectedAccount = null;

    public $manualSlip;

    public function mount(Invoice $invoice): void
    {
        $user = Auth::user();

        // Fail-closed ownership: the invoice must belong to the authed user
        // EITHER via its membership request OR via its member row. Renewal
        // invoices (and member-imported invoices) can have a null
        // membership_request_id while carrying member_id, so checking only the
        // request would 403 a member opening their own renewal invoice from the
        // dashboard Pay-now link. Both members.user_id and the request user_id
        // resolve to the genuine owner — this never widens access beyond the
        // authed member's own invoices.
        $ownedByRequest = $invoice->membershipRequest?->user_id === $user?->id;
        $ownedByMember = $invoice->member?->user_id === $user?->id;

        if ($user === null || (! $ownedByRequest && ! $ownedByMember)) {
            abort(403);
        }

        $this->invoice = $invoice->load($this->relations());

        if ($this->invoice->paymentMethod?->paymentAccounts->isNotEmpty()) {
            $this->selectedAccount = $this->invoice->paymentMethod->paymentAccounts->first()->id;
        }
    }

    public function updatedManualSlip(): void
    {
        $this->validate([
            'manualSlip' => ['nullable', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);
    }

    public function submitManualSlip(ManualSlipService $manualSlipService): void
    {
        // Server-side mirror of the view's CTA rule. Without this a member with a
        // stale tab (opened before an admin approved/received their slip) could
        // still POST a second slip and see a raw exception. Refuse in the state
        // machine's own terms instead.
        if (! MemberInvoiceState::acceptsSlip($this->state())) {
            throw ValidationException::withMessages([
                'manualSlip' => [__('member_dashboard.invoices.errors.not_accepting_payment')],
            ]);
        }

        $this->validate([
            'manualSlip' => ['required', 'file', 'max:5120', 'mimes:pdf,jpg,jpeg,png'],
        ]);

        $account = null;

        if ($this->selectedAccount) {
            $account = PaymentMethodAccount::query()->where('is_active', true)->find($this->selectedAccount);

            if (! $account || $account->payment_method_id !== $this->invoice->payment_method_id) {
                throw ValidationException::withMessages([
                    'selectedAccount' => [__('Selected payment instructions are not available.')],
                ]);
            }
        }

        $fileModel = $this->storeSlip();

        $manualSlipService->submitSlip(
            $this->invoice->fresh(),
            $fileModel,
            Auth::id(),
            $account
        );

        $this->manualSlip = null;

        $this->invoice = $this->invoice->fresh($this->relations());

        $this->dispatch('notify', type: 'success', message: __('member_dashboard.invoices.review.submitted_toast'));
    }

    public function render()
    {
        $state = $this->state();
        $latestPayment = MemberInvoiceState::latestPayment($this->invoice);

        return view('livewire.user.invoices.show', [
            'invoice' => $this->invoice,
            'state' => $state,
            'cta' => MemberInvoiceState::cta($state),
            'acceptsSlip' => MemberInvoiceState::acceptsSlip($state),
            'latestPayment' => $latestPayment,
            'latestSlipUrl' => $this->slipUrl($latestPayment),
            'paymentAccounts' => $this->invoice->paymentMethod?->paymentAccounts ?? collect(),
        ]);
    }

    /**
     * The member-facing state, from the invoice + its latest payment row.
     */
    private function state(): string
    {
        return MemberInvoiceState::for($this->invoice);
    }

    /**
     * A short-lived signed URL that previews the member's OWN slip in the browser.
     *
     * The private-file route is gated by `signed.or.sanctum`, and
     * PrivateFileDownloadController re-checks that the `payments/slips/{invoice}`
     * path really belongs to the authed member — so signing here grants nothing
     * the member could not already reach.
     */
    private function slipUrl(?Payment $payment): ?string
    {
        if (! $payment?->slip_path) {
            return null;
        }

        return URL::temporarySignedRoute('files.private', now()->addMinutes(15), [
            'path' => $payment->slip_path,
            'preview' => 1,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function relations(): array
    {
        return [
            'paymentMethod.paymentAccounts' => fn ($query) => $query->orderBy('sort_order')->where('is_active', true),
            'payments.submittedBy',
            'payments.reviewedBy',
            'markedPaidBy',
        ];
    }

    private function storeSlip()
    {
        $disk = 'private';
        $path = $this->manualSlip->store('payments/slips/'.$this->invoice->id, $disk);

        return File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $this->manualSlip->getClientOriginalName(),
            'mime_type' => $this->manualSlip->getMimeType(),
            'size' => $this->manualSlip->getSize(),
            'scope' => 'private',
            'collection' => 'payment_slip',
        ]);
    }
}
