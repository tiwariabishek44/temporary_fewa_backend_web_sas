<?php

namespace App\Livewire\Superadmin\Billing;

use App\Models\TenantInvoice;
use App\Models\TenantPayment;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

class InvoiceDetail extends Component
{
    public TenantInvoice $invoice;

    // Record-payment form state
    public string $payAmount = '';

    public string $payMethod = 'bank_transfer';

    public string $payReference = '';

    public string $payNotes = '';

    public function mount(): void
    {
        $this->invoice->load(['tenant', 'subscription.plan', 'payments.verifier']);

        $remaining = $this->remaining();
        $this->payAmount = $remaining > 0 ? number_format($remaining, 2, '.', '') : '0.00';
    }

    public function rules(): array
    {
        return [
            'payAmount' => ['required', 'numeric', 'min:0.01'],
            'payMethod' => ['required', 'string', 'max:50', Rule::in(['bank_transfer', 'cash', 'cheque', 'esewa', 'khalti', 'other'])],
            'payReference' => ['nullable', 'string', 'max:255'],
            'payNotes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function recordPayment(): void
    {
        $this->validate();

        TenantPayment::create([
            'tenant_id' => $this->invoice->tenant_id,
            'invoice_id' => $this->invoice->id,
            'amount' => $this->payAmount,
            'currency' => $this->invoice->currency,
            'method' => $this->payMethod,
            'reference_number' => $this->payReference !== '' ? $this->payReference : null,
            'status' => 'pending',
            'notes' => $this->payNotes !== '' ? $this->payNotes : null,
        ]);

        $this->reset(['payAmount', 'payReference', 'payNotes']);
        $this->payMethod = 'bank_transfer';
        $this->refreshInvoice();
        $this->payAmount = number_format($this->remaining(), 2, '.', '');

        session()->flash('message', 'Payment recorded — pending verification.');
    }

    public function verifyPayment(int $paymentId): void
    {
        $payment = TenantPayment::where('invoice_id', $this->invoice->id)
            ->whereKey($paymentId)
            ->firstOrFail();

        $payment->update([
            'status' => 'verified',
            'verified_by' => auth('superadmin')->id(),
            'verified_at' => now(),
        ]);

        $this->refreshInvoice();
        $this->maybeMarkInvoicePaid();

        session()->flash('message', 'Payment verified.');
    }

    public function rejectPayment(int $paymentId): void
    {
        $payment = TenantPayment::where('invoice_id', $this->invoice->id)
            ->whereKey($paymentId)
            ->firstOrFail();

        $payment->update([
            'status' => 'rejected',
            'verified_by' => auth('superadmin')->id(),
            'verified_at' => now(),
        ]);

        $this->refreshInvoice();
        session()->flash('message', 'Payment rejected.');
    }

    public function voidInvoice(): void
    {
        if ($this->invoice->status === 'paid') {
            session()->flash('error', 'Cannot void a paid invoice.');
            return;
        }

        $this->invoice->update(['status' => 'void']);
        $this->refreshInvoice();
        session()->flash('message', 'Invoice voided.');
    }

    protected function refreshInvoice(): void
    {
        $this->invoice = TenantInvoice::with(['tenant', 'subscription.plan', 'payments.verifier'])
            ->findOrFail($this->invoice->id);
    }

    protected function maybeMarkInvoicePaid(): void
    {
        $verifiedTotal = (float) $this->invoice->payments->where('status', 'verified')->sum('amount');

        if ($verifiedTotal >= (float) $this->invoice->total && $this->invoice->status !== 'paid') {
            $this->invoice->update([
                'status' => 'paid',
                'paid_at' => now(),
            ]);
            $this->refreshInvoice();
        }
    }

    public function remaining(): float
    {
        $verified = (float) $this->invoice->payments->where('status', 'verified')->sum('amount');
        return max(0.0, (float) $this->invoice->total - $verified);
    }

    public function render(): View
    {
        return view('livewire.superadmin.billing.invoice-detail', [
            'remaining' => $this->remaining(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Invoice ' . $this->invoice->invoice_number,
        ]);
    }
}
