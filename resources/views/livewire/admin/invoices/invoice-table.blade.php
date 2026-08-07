<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search reference, member, or email…')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count invoice|:count invoices', $invoices->total(), ['count' => $invoices->total()]) }}</div>

        @if ($invoices->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($invoices as $mInvoice)
                    @php
                        $mName = optional($mInvoice->member?->user)->name ?? optional($mInvoice->membershipRequest)->name ?? '—';
                        $mAmount = 'NPR '.number_format((float) $mInvoice->amount_npr, 2);
                        $mVariant = match ($mInvoice->status) {
                            \App\Models\Invoice::STATUS_PAID => 'success',
                            \App\Models\Invoice::STATUS_VOID => 'danger',
                            default => 'warning',
                        };
                        $mStatusLabel = $statuses[$mInvoice->status] ?? $mInvoice->status;
                    @endphp
                    <x-admin.mobile.list-row
                        wire:click="toggleInvoice({{ $mInvoice->id }})"
                        style="cursor: pointer;"
                        :title="$mInvoice->reference_no"
                        :subtitle="trim($mName.' · '.$mAmount)"
                        :status="$mVariant"
                        :status-label="$mStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-receipt text-3xl"></i>
                    <p class="text-sm">{{ __('No invoices found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <header class="hidden md:flex admin-toolbar flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search reference, member, or email…') }}"
                class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">
        </div>
    </header>

    <section class="hidden md:block border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-5">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.status.issued') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="status" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Invoice type') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="invoiceType" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All types') }}</option>
                    @foreach ($invoiceTypes as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Membership type') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="membershipType" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All membership types') }}</option>
                    @foreach ($membershipTypes as $type)
                        <option value="{{ $type->id }}">{{ app()->getLocale() === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Issued from') }}</label>
                <input type="date" wire:model.live="issuedFrom"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Issued to') }}</label>
                <input type="date" wire:model.live="issuedTo"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            </div>
        </div>
    </section>

    <section class="md:border md:border-border md:bg-white md:shadow-sm">
        <div class="hidden md:block overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Reference') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Member / Request') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Membership type') }}</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Amount') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Issued at') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($invoices as $invoice)
                        <tr class="hover:bg-surface-2/60">
                            <td data-label="{{ __('Reference') }}" class="px-4 py-3 text-sm font-semibold text-text">{{ $invoice->reference_no }}</td>
                            <td data-label="{{ __('Member / Request') }}" class="px-4 py-3 text-sm text-text">
                                {{ optional($invoice->member?->user)->name ?? optional($invoice->membershipRequest)->name ?? '—' }}
                                <div class="text-xs text-text-muted">{{ $invoice->membershipRequest?->email ?? $invoice->member?->user?->email }}</div>
                            </td>
                            <td data-label="{{ __('Membership type') }}" class="px-4 py-3 text-sm text-text">
                                @php
                                    $type = $invoice->membershipRequest?->membershipType;
                                @endphp
                                {{ $type ? (app()->getLocale() === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en) : '—' }}
                            </td>
                            <td data-label="{{ __('Amount') }}" class="px-4 py-3 text-right text-sm font-semibold text-text">NPR {{ number_format((float) $invoice->amount_npr, 2) }}</td>
                            <td data-label="{{ __('Status') }}" class="px-4 py-3 text-sm">
                                <span class="inline-flex items-center px-3 py-1 text-xs font-semibold {{ $invoice->status === \App\Models\Invoice::STATUS_PAID ? 'bg-status-success/10 text-status-success' : ($invoice->status === \App\Models\Invoice::STATUS_VOID ? 'bg-status-danger/10 text-status-danger' : 'bg-status-warning/10 text-status-warning') }}">
                                    {{ $statuses[$invoice->status] ?? $invoice->status }}
                                </span>
                            </td>
                            <td data-label="{{ __('Issued at') }}" class="px-4 py-3 text-sm text-text">{{ optional($invoice->issued_at)?->toDayDateTimeString() }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                <button type="button" wire:click="toggleInvoice({{ $invoice->id }})" class="text-sm font-semibold text-brand-primary hover:underline">
                                    {{ $openInvoiceId === $invoice->id ? __('Hide') : __('View') }}
                                </button>
                            </td>
                        </tr>
                        @if ($openInvoiceId === $invoice->id)
                            <tr class="bg-surface">
                                <td colspan="7" class="px-6 py-4 text-sm text-text">
                                    <div class="grid gap-3 md:grid-cols-4">
                                        <div>
                                            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Invoice type') }}</p>
                                            <p>{{ $invoiceTypes[$invoice->invoice_type] ?? ucfirst($invoice->invoice_type) }}</p>
                                        </div>
                                        <div>
                                            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Due at') }}</p>
                                            <p>{{ optional($invoice->due_at)?->toFormattedDateString() ?? '—' }}</p>
                                        </div>
                                        <div>
                                            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Paid at') }}</p>
                                            <p>{{ optional($invoice->paid_at)?->toDayDateTimeString() ?? '—' }}</p>
                                        </div>
                                        <div>
                                            <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Payment method') }}</p>
                                            <p>{{ $invoice->paymentMethod?->name_en ?? '—' }}</p>
                                        </div>
                                    </div>
                                    <div class="mt-4 grid gap-4 md:grid-cols-2">
                                        <div class="space-y-3">
                                            <div>
                                                <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Marked paid by') }}</p>
                                                <p>{{ $invoice->markedPaidBy?->name ?? '—' }}</p>
                                                <p class="text-xs text-text-muted">{{ optional($invoice->marked_paid_at)?->toDayDateTimeString() ?? '—' }}</p>
                                            </div>
                                            @if ($invoice->manual_payment_note)
                                                <div class=" border border-border bg-white p-3 text-sm text-text">
                                                    <p class="font-semibold">{{ __('Manual payment note') }}</p>
                                                    <p class="mt-1 text-text-muted">{{ $invoice->manual_payment_note }}</p>
                                                </div>
                                            @endif
                                        </div>
                                        @if ($invoice->payments->isNotEmpty())
                                            <div class=" border border-border bg-white p-3 text-sm text-text">
                                                <p class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('payments.admin.request_payments.title') }}</p>
                                                <div class="mt-2 space-y-2">
                                                    @foreach ($invoice->payments as $payment)
                                                        @php
                                                            $slipPreviewUrl = $payment->slip_path
                                                                ? URL::signedRoute('files.private', ['path' => $payment->slip_path, 'preview' => 1])
                                                                : null;
                                                            $slipDownloadUrl = $payment->slip_path
                                                                ? URL::signedRoute('files.private', ['path' => $payment->slip_path])
                                                                : null;
                                                        @endphp
                                                        <div class="flex flex-col gap-1 border border-surface-2 bg-surface p-3 text-xs">
                                                            <div class="flex flex-wrap items-center justify-between gap-2">
                                                                <span class="font-semibold">{{ optional($payment->submitted_at)?->toDayDateTimeString() ?? __('—') }}</span>
                                                                <span class="inline-flex items-center px-2 py-1 text-[0.6875rem] font-semibold
                                                                    {{ $payment->status === \App\Models\Payment::STATUS_SUCCEEDED ? 'bg-success/10 text-success' : ($payment->status === \App\Models\Payment::STATUS_FAILED ? 'bg-danger/10 text-danger' : 'bg-warning/10 text-warning') }}">
                                                                    {{ __('payments.status.'.$payment->status) }}
                                                                </span>
                                                            </div>
                                                            @if ($slipPreviewUrl)
                                                                <div class="flex flex-wrap items-center gap-2">
                                                                    <button
                                                                        type="button"
                                                                        class="inline-flex items-center gap-2 font-semibold text-brand-primary hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-primary/60"
                                                                        data-document-preview-trigger
                                                                        data-document-preview-url="{{ $slipPreviewUrl }}"
                                                                        data-document-preview-download="{{ $slipDownloadUrl }}"
                                                                        data-document-preview-title="{{ __('payments.admin.request_payments.view_slip') }}"
                                                                    >
                                                                        {{ __('payments.admin.request_payments.view_slip') }}
                                                                    </button>
                                                                    @if ($slipDownloadUrl)
                                                                        <a href="{{ $slipDownloadUrl }}" class="text-brand-primary hover:underline">
                                                                            {{ __('payments.admin.request_payments.download_slip') }}
                                                                        </a>
                                                                    @endif
                                                                </div>
                                                            @else
                                                                <span class="text-text-muted">{{ __('payments.admin.request_payments.no_slip') }}</span>
                                                            @endif
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                        <div class="space-y-3">
                                            @if ($invoice->status !== \App\Models\Invoice::STATUS_PAID)
                                                <div class="space-y-1">
                                                    <label class="text-xs font-semibold uppercase tracking-wide text-text-muted" for="mark-note-{{ $invoice->id }}">{{ __('Mark as paid note (optional)') }}</label>
                                                    <textarea id="mark-note-{{ $invoice->id }}" rows="3" wire:model.defer="manualNotes.{{ $invoice->id }}" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                                </div>
                                                <div class="flex flex-wrap gap-2">
                                                    <button type="button" wire:click="markPaid({{ $invoice->id }})" class="btn-primary text-sm" wire:loading.attr="disabled" wire:target="markPaid({{ $invoice->id }})">
                                                        <span wire:loading.remove wire:target="markPaid({{ $invoice->id }})">{{ __('Mark as paid') }}</span>
                                                        <span wire:loading wire:target="markPaid({{ $invoice->id }})">{{ __('Saving…') }}</span>
                                                    </button>
                                                    <div class="flex-1 space-y-1">
                                                        <label class="text-xs font-semibold uppercase tracking-wide text-text-muted" for="void-note-{{ $invoice->id }}">{{ __('Void reason') }}</label>
                                                        <textarea id="void-note-{{ $invoice->id }}" rows="2" wire:model.defer="voidNotes.{{ $invoice->id }}" class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                                        @error('voidNotes.'.$invoice->id)
                                                            <p class="text-xs text-status-danger">{{ $message }}</p>
                                                        @enderror
                                                    </div>
                                                    <button type="button" wire:click="voidInvoice({{ $invoice->id }})" class="btn text-sm text-danger" wire:loading.attr="disabled" wire:target="voidInvoice({{ $invoice->id }})">
                                                        <span wire:loading.remove wire:target="voidInvoice({{ $invoice->id }})">{{ __('Void invoice') }}</span>
                                                        <span wire:loading wire:target="voidInvoice({{ $invoice->id }})">{{ __('Voiding…') }}</span>
                                                    </button>
                                                </div>
                                            @else
                                                <div class=" border border-status-success/30 bg-status-success/10 p-3 text-sm text-status-success">
                                                    {{ __('This invoice is settled.') }}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    @if ($invoice->notes)
                                        <div class="mt-4 border border-brand-primary/30 bg-brand-primary/5 p-3 text-sm text-text">
                                            <p class="font-semibold">{{ __('common.notes') }}</p>
                                            <p class="mt-1 text-text-muted">{{ $invoice->notes }}</p>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-receipt" title="No invoices found" description="No invoices match your current filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <x-pagination.summary :paginator="$invoices" class="border-t border-border px-4 py-3" />
    </section>
</div>
