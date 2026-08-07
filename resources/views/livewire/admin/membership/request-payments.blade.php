<div class="space-y-6">
    <div class=" border border-border bg-white p-6 shadow-sm">
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
            <div>
                <h3 class="text-lg font-semibold text-text">{{ __('payments.admin.request_payments.title') }}</h3>
                <p class="text-sm text-text-muted">{{ __('payments.admin.request_payments.subtitle') }}</p>
            </div>
            @if ($invoice)
                <span class="inline-flex items-center gap-2 px-3 py-1 text-xs font-semibold
                    {{ $invoice->status === \App\Models\Invoice::STATUS_PAID ? 'bg-status-success/10 text-status-success' : 'bg-status-warning/10 text-status-warning' }}">
                    {{ __('payments.status.'.$invoice->status) }}
                </span>
            @endif
        </div>

        @if ($invoice)
            <dl class="mt-4 grid gap-4 md:grid-cols-3">
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('payments.admin.request_payments.reference') }}</dt>
                    <dd class="text-sm font-medium text-text">{{ $invoice->reference_no }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('payments.admin.request_payments.amount') }}</dt>
                    <dd class="text-sm font-medium text-text">NPR {{ number_format($invoice->amount_npr, 2) }}</dd>
                </div>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-text-muted">{{ __('payments.admin.request_payments.due_at') }}</dt>
                    <dd class="text-sm font-medium text-text">
                        {{ $invoice->due_at ? $invoice->due_at->toFormattedDateString() : __('payments.admin.request_payments.due_not_set') }}
                    </dd>
                </div>
            </dl>
            <div class="mt-4 border border-border bg-surface p-4 text-sm text-text">
                <p class="font-semibold">{{ $invoice->paymentMethod?->name_en }}</p>
                <p class="mt-1 text-text-muted">{{ $invoice->paymentMethod?->instructions_en }}</p>
            </div>
            @if ($invoice->marked_paid_at)
                <div class="mt-4 border border-status-success/30 bg-status-success/10 p-4 text-xs text-status-success">
                    {{ __('payments.admin.request_payments.marked_paid_info', [
                        'name' => $invoice->markedPaidBy?->name ?? __('payments.admin.request_payments.unknown_reviewer'),
                        'timestamp' => $invoice->marked_paid_at->toDayDateTimeString(),
                    ]) }}
                </div>
            @endif
            @if ($invoice->manual_payment_note)
                <div class="mt-3 border border-border bg-surface p-3 text-xs text-text-muted">
                    <span class="font-semibold text-text">{{ __('payments.admin.request_payments.manual_note_label') }}:</span>
                    {{ $invoice->manual_payment_note }}
                </div>
            @endif
            @if ($invoice->notes)
                <div class="mt-4 border border-brand-primary/30 bg-brand-primary/5 p-4 text-sm text-text">
                    <p class="font-semibold">{{ __('payments.admin.request_payments.notes_heading') }}</p>
                    <p class="mt-2 text-text-muted">{{ $invoice->notes }}</p>
                </div>
            @endif
        @else
            <p class="mt-4 text-sm text-text-muted">{{ __('payments.admin.request_payments.no_invoice') }}</p>
        @endif
    </div>

    @if (! $paymentRequired && ! $invoice)
        <div class="border border-brand-primary/30 bg-brand-primary/10 p-4 text-sm text-brand-primary">
            {{ __('No payment required for this membership type/plan.') }}
        </div>
    @elseif (! $invoice)
        <form wire:submit.prevent="createInvoice" class=" border border-border bg-white p-6 shadow-sm">
            <h4 class="text-lg font-semibold text-text">{{ __('payments.admin.request_payments.issue_title') }}</h4>
            <div class="mt-4 grid gap-4 md:grid-cols-2">
                <div class="space-y-2">
                    <label class="text-sm font-medium text-text">{{ __('payments.admin.form.amount') }}</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-3 flex items-center text-xs font-semibold text-text-muted">NPR</span>
                        <input type="number" step="0.01" min="0" wire:model.defer="amount"
                            class="w-full border border-border px-4 py-2 pl-12 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    </div>
                    @error('amount')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div class="space-y-2">
                    <label class="text-sm font-medium text-text">{{ __('payments.admin.form.due_date') }}</label>
                    <input type="date" wire:model.defer="dueDate"
                        class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @error('dueDate')
                        <p class="text-xs text-status-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
            <div class="mt-4 space-y-2">
                <label class="text-sm font-medium text-text">{{ __('payments.admin.form.notes') }}</label>
                <textarea rows="3" wire:model.defer="notes"
                    class="w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                @error('notes')
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
            <div class="mt-6 flex justify-end">
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:loading.class="opacity-75 cursor-wait">{{ __('payments.admin.request_payments.issue_button') }}</button>
            </div>
        </form>
    @endif

    @if ($invoice && $payments->isNotEmpty())
        <div class=" border border-border bg-white p-6 shadow-sm">
            <h4 class="text-lg font-semibold text-text">{{ __('payments.admin.request_payments.slips_heading') }}</h4>
            <div class="mt-4 space-y-4">
                @foreach ($payments as $payment)
                    <article class=" border border-border bg-surface p-4 text-sm text-text">
                        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <div>
                                <p class="font-semibold">
                                    {{ __('payments.admin.request_payments.submitted_by', ['name' => $payment->submittedBy?->name ?? __('payments.admin.request_payments.unknown_user')]) }}
                                </p>
                                <p class="text-xs text-text-muted">
                                    {{ $payment->submitted_at?->toDayDateTimeString() }}
                                </p>
                                <p class="mt-1 text-[11px] text-text-muted">
                                    {{ __('payments.admin.request_payments.method_label', ['method' => \Illuminate\Support\Str::headline($payment->method)]) }} ·
                                    {{ __('payments.admin.request_payments.source_label', ['source' => \Illuminate\Support\Str::headline($payment->source)]) }}
                                </p>
                            </div>
                            @php
                                $slipPreviewUrl = $payment->slip_path
                                    ? URL::signedRoute('files.private', ['path' => $payment->slip_path, 'preview' => 1])
                                    : null;
                                $slipDownloadUrl = $payment->slip_path
                                    ? URL::signedRoute('files.private', ['path' => $payment->slip_path])
                                    : null;
                            @endphp
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="inline-flex items-center px-2 py-1 text-xs font-semibold {{ $payment->status === \App\Models\Payment::STATUS_SUCCEEDED ? 'bg-status-success/10 text-status-success' : ($payment->status === \App\Models\Payment::STATUS_FAILED ? 'bg-status-danger/10 text-status-danger' : 'bg-status-warning/10 text-status-warning') }}">
                                    {{ __('payments.status.'.$payment->status) }}
                                </span>
                                <button
                                    type="button"
                                    @if (! $slipPreviewUrl) disabled @endif
                                    class="inline-flex items-center gap-2 text-xs font-semibold text-brand-primary hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary/60 {{ $slipPreviewUrl ? '' : 'cursor-not-allowed opacity-50' }}"
                                    data-document-preview-trigger
                                    @if ($slipPreviewUrl)
                                        data-document-preview-url="{{ $slipPreviewUrl }}"
                                        data-document-preview-download="{{ $slipDownloadUrl }}"
                                        data-document-preview-title="{{ __('payments.admin.request_payments.view_slip') }}"
                                    @endif
                                >
                                    {{ __('payments.admin.request_payments.view_slip') }}
                                </button>
                                @if ($slipDownloadUrl)
                                    <a
                                        href="{{ $slipDownloadUrl }}"
                                        class="inline-flex items-center gap-2 text-xs font-semibold text-brand-primary hover:underline"
                                    >
                                        {{ __('payments.admin.request_payments.download_slip') }}
                                    </a>
                                @endif
                            </div>
                        </div>

                        @if ($payment->review_notes)
                            <p class="mt-2 text-xs text-text-muted">{{ __('payments.admin.request_payments.review_notes') }}: {{ $payment->review_notes }}</p>
                        @endif

                        @if ($payment->status === \App\Models\Payment::STATUS_PENDING_REVIEW)
                            <div class="mt-4 grid gap-3 md:grid-cols-3">
                                <div class="md:col-span-2">
                                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.admin.request_payments.add_note') }}</label>
                                    <textarea rows="2" wire:model.defer="reviewNotes.{{ $payment->id }}"
                                        class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                </div>
                                <div class="flex items-end justify-end gap-3">
                                    <button type="button" wire:click="rejectPayment({{ $payment->id }})"
                                        class="btn-outline text-sm">{{ __('payments.admin.request_payments.reject_button') }}</button>
                                    <button type="button" wire:click="approvePayment({{ $payment->id }})"
                                        class="btn-primary text-sm">{{ __('payments.admin.request_payments.approve_button') }}</button>
                                </div>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        </div>
    @elseif ($invoice)
        <div class=" border border-border bg-white p-6 text-sm text-text-muted shadow-sm">
            {{ __('payments.admin.request_payments.no_slips') }}
        </div>
    @endif
</div>
