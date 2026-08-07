<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex items-center gap-4">
            <a href="{{ route('superadmin.billing.index') }}"
                class="rounded-lg p-2 text-gray-400 transition hover:bg-gray-800 hover:text-white">
                <i class="ph ph-arrow-left text-lg"></i>
            </a>
            <div>
                <h1 class="font-mono text-2xl font-bold text-white">{{ $invoice->invoice_number }}</h1>
                <p class="mt-1 text-sm text-gray-400">
                    Issued {{ $invoice->created_at->format('M d, Y') }}
                    · Tenant
                    <a href="{{ route('superadmin.tenants.show', $invoice->tenant) }}" class="text-brand-primary hover:text-brand-primary">
                        {{ $invoice->tenant?->name }}
                    </a>
                </p>
            </div>
        </div>
        <div>
            @php
                $statusClasses = [
                    'draft' => 'border-gray-700 bg-gray-800 text-gray-400',
                    'sent' => 'border-brand-primary bg-blue-900/40 text-brand-primary',
                    'paid' => 'border-status-success bg-emerald-900/40 text-status-success',
                    'overdue' => 'border-status-danger bg-red-900/40 text-status-danger',
                    'void' => 'border-gray-700 bg-gray-800 text-gray-500 line-through',
                ];
            @endphp
            <span class="inline-flex items-center rounded-full border px-3 py-1 text-xs font-medium {{ $statusClasses[$invoice->status] ?? '' }}">
                {{ ucfirst($invoice->status) }}
            </span>
        </div>
    </div>

    @if (session()->has('message'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">{{ session('message') }}</div>
    @endif
    @if (session()->has('error'))
        <div class="rounded-lg border border-red-800 bg-red-900/30 px-4 py-3 text-sm text-status-danger">{{ session('error') }}</div>
    @endif

    {{-- Summary --}}
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6 lg:col-span-2">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Line Items</h3>
            <table class="w-full text-sm">
                <thead class="border-b border-gray-800 text-xs uppercase text-gray-500">
                    <tr>
                        <th class="pb-2 text-left">Description</th>
                        <th class="pb-2 text-right">Qty</th>
                        <th class="pb-2 text-right">Unit</th>
                        <th class="pb-2 text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800/50">
                    @foreach (($invoice->line_items ?? []) as $line)
                        <tr>
                            <td class="py-2 text-gray-200">{{ $line['description'] ?? '—' }}</td>
                            <td class="py-2 text-right text-gray-300">{{ $line['quantity'] ?? 1 }}</td>
                            <td class="py-2 text-right text-gray-300">{{ number_format((float) ($line['unit_price'] ?? 0), 2) }}</td>
                            <td class="py-2 text-right text-gray-200">{{ number_format((float) ($line['amount'] ?? 0), 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <dl class="mt-6 space-y-1 border-t border-gray-800 pt-4 text-sm">
                <div class="flex justify-between text-gray-400">
                    <dt>Subtotal</dt>
                    <dd>{{ $invoice->currency }} {{ number_format((float) $invoice->subtotal, 2) }}</dd>
                </div>
                <div class="flex justify-between text-gray-400">
                    <dt>Usage charges</dt>
                    <dd>{{ $invoice->currency }} {{ number_format((float) $invoice->usage_charges, 2) }}</dd>
                </div>
                <div class="flex justify-between text-gray-400">
                    <dt>Tax</dt>
                    <dd>{{ $invoice->currency }} {{ number_format((float) $invoice->tax, 2) }}</dd>
                </div>
                <div class="flex justify-between border-t border-gray-800 pt-2 text-base font-semibold text-white">
                    <dt>Total</dt>
                    <dd>{{ $invoice->currency }} {{ number_format((float) $invoice->total, 2) }}</dd>
                </div>
                <div class="flex justify-between pt-1 text-xs text-status-warning">
                    <dt>Remaining</dt>
                    <dd>{{ $invoice->currency }} {{ number_format($remaining, 2) }}</dd>
                </div>
            </dl>

            @if ($invoice->notes)
                <p class="mt-4 rounded border border-gray-800 bg-gray-800/40 p-3 text-xs text-gray-400">{{ $invoice->notes }}</p>
            @endif
        </div>

        <div class="space-y-4">
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-400">Details</h3>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-500">Plan</dt><dd class="text-gray-200">{{ $invoice->subscription?->plan?->name ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Cycle</dt><dd class="text-gray-200 capitalize">{{ $invoice->subscription?->billing_cycle ?? '—' }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Period</dt><dd class="text-gray-200 text-xs">{{ $invoice->period_start?->format('M d') }} → {{ $invoice->period_end?->format('M d, Y') }}</dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Due</dt><dd class="text-gray-200">{{ $invoice->due_date?->format('M d, Y') ?? '—' }}</dd></div>
                    @if ($invoice->paid_at)
                        <div class="flex justify-between"><dt class="text-gray-500">Paid at</dt><dd class="text-status-success">{{ $invoice->paid_at->format('M d, Y H:i') }}</dd></div>
                    @endif
                </dl>
            </div>

            @if (! in_array($invoice->status, ['paid', 'void']))
                <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
                    <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-400">Actions</h3>
                    <button wire:click="voidInvoice"
                        wire:confirm="Void this invoice? It will no longer count toward dunning."
                        class="w-full rounded-lg border border-red-800 px-3 py-2 text-sm font-medium text-status-danger transition hover:bg-red-900/30">
                        Void Invoice
                    </button>
                </div>
            @endif
        </div>
    </div>

    {{-- Record payment --}}
    @if ($invoice->status !== 'paid' && $invoice->status !== 'void' && $remaining > 0)
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h3 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Record Payment</h3>
            <form wire:submit="recordPayment" class="grid gap-4 md:grid-cols-4">
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Amount ({{ $invoice->currency }}) *</label>
                    <input type="number" step="0.01" min="0.01" wire:model="payAmount"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('payAmount') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Method *</label>
                    <select wire:model="payMethod"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                        <option value="bank_transfer">Bank Transfer</option>
                        <option value="cash">Cash</option>
                        <option value="cheque">Cheque</option>
                        <option value="esewa">eSewa</option>
                        <option value="khalti">Khalti</option>
                        <option value="other">Other</option>
                    </select>
                    @error('payMethod') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Reference</label>
                    <input type="text" wire:model="payReference" placeholder="Slip / txn ID"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                    @error('payReference') <p class="text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="space-y-1">
                    <label class="text-sm font-medium text-gray-300">Notes</label>
                    <input type="text" wire:model="payNotes"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                </div>
                <div class="md:col-span-4 flex justify-end">
                    <button type="submit" class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-brand-primary">
                        <i class="ph ph-plus text-base"></i> Record (Pending Verification)
                    </button>
                </div>
            </form>
        </div>
    @endif

    {{-- Payments --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="border-b border-gray-800 px-4 py-3">
            <h3 class="text-sm font-semibold text-white">Payments</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-800 text-sm">
                <thead class="bg-gray-800/50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 text-left">When</th>
                        <th class="px-4 py-3 text-left">Method</th>
                        <th class="px-4 py-3 text-left">Reference</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-4 py-3 text-left">Status</th>
                        <th class="px-4 py-3 text-left">Verified by</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800/50">
                    @forelse ($invoice->payments as $payment)
                        @php
                            $payClasses = [
                                'pending' => 'border-status-warning bg-amber-900/40 text-status-warning',
                                'verified' => 'border-status-success bg-emerald-900/40 text-status-success',
                                'rejected' => 'border-status-danger bg-red-900/40 text-status-danger',
                            ];
                        @endphp
                        <tr>
                            <td class="px-4 py-3 text-xs text-gray-400">{{ $payment->created_at->format('M d, Y H:i') }}</td>
                            <td class="px-4 py-3 text-gray-200 capitalize">{{ str_replace('_', ' ', $payment->method) }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-gray-400">{{ $payment->reference_number ?? '—' }}</td>
                            <td class="px-4 py-3 text-right text-gray-200">{{ $payment->currency }} {{ number_format((float) $payment->amount, 2) }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-xs font-medium {{ $payClasses[$payment->status] ?? '' }}">
                                    {{ ucfirst($payment->status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs text-gray-400">
                                @if ($payment->verifier)
                                    {{ $payment->verifier->name }}
                                    <div class="text-gray-600">{{ $payment->verified_at?->format('M d, Y H:i') }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($payment->status === 'pending')
                                    <div class="flex items-center justify-end gap-2">
                                        <button wire:click="verifyPayment({{ $payment->id }})"
                                            class="rounded p-1 text-status-success transition hover:bg-emerald-900/30" title="Verify">
                                            <i class="ph ph-check-circle text-base"></i>
                                        </button>
                                        <button wire:click="rejectPayment({{ $payment->id }})"
                                            wire:confirm="Reject this payment?"
                                            class="rounded p-1 text-status-danger transition hover:bg-red-900/30" title="Reject">
                                            <i class="ph ph-x-circle text-base"></i>
                                        </button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-sm text-gray-500">No payments recorded yet</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
