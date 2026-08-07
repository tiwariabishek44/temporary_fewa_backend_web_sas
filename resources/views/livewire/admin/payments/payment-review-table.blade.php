<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" class="mb-3" :placeholder="__('Search reference or member…')" />

        <div class="am-caption">{{ trans_choice(':count payment|:count payments', $payments->total(), ['count' => $payments->total()]) }}</div>

        @if ($payments->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($payments as $payment)
                    @php
                        $mVariant = match ($payment->status) {
                            \App\Models\Payment::STATUS_SUCCEEDED => 'success',
                            \App\Models\Payment::STATUS_FAILED => 'danger',
                            \App\Models\Payment::STATUS_PENDING_REVIEW => 'warning',
                            default => 'info',
                        };
                        $mTitle = $payment->submittedBy?->name ?? __('Unknown');
                        $mRef = $payment->invoice?->reference_no ?? '—';
                        $mAmount = 'NPR '.number_format((float) $payment->amount_npr, 2);
                        $mSub = trim($mRef.' · '.$mAmount);
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mTitle"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="$statuses[$payment->status] ?? $payment->status" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-credit-card text-3xl"></i>
                    <p class="text-sm">{{ __('No payments found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+) --}}
    <header class="hidden admin-toolbar md:flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search reference or member…') }}"
                class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">
        </div>
    </header>

    <section class="hidden md:block border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-3 md:grid-cols-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="status" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All statuses') }}</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Method') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="method" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All methods') }}</option>
                    <option value="{{ \App\Models\Payment::METHOD_MANUAL_SLIP }}">{{ __('Manual slip') }}</option>
                    <option value="{{ \App\Models\Payment::METHOD_GATEWAY_CARD }}">{{ __('Gateway (card)') }}</option>
                </x-admin.select>
            </div>
        </div>
    </section>

    <section class="hidden md:block border border-border bg-white shadow-sm">
        <div wire:loading.delay class="flex items-center gap-2 py-2 text-xs text-text-muted">
            <i class="ph ph-circle-notch animate-spin"></i>
            {{ __('Loading…') }}
        </div>
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Reference') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Member') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Submitted at') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('common.notes') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($payments as $payment)
                        <tr class="hover:bg-surface-2/60">
                            <td data-label="{{ __('Reference') }}" class="px-4 py-3 text-sm font-semibold text-text">{{ $payment->invoice?->reference_no ?? '—' }}</td>
                            <td data-label="{{ __('Member') }}" class="px-4 py-3 text-sm text-text">
                                {{ $payment->submittedBy?->name ?? '—' }}
                                <div class="text-xs text-text-muted">{{ $payment->submittedBy?->email ?? '—' }}</div>
                            </td>
                            <td data-label="{{ __('Submitted at') }}" class="px-4 py-3 text-sm text-text">{{ optional($payment->submitted_at)?->toDayDateTimeString() }}</td>
                            <td data-label="{{ __('Status') }}" class="px-4 py-3 text-sm">
                                <span class="inline-flex items-center px-3 py-1 text-xs font-semibold {{ $payment->status === \App\Models\Payment::STATUS_SUCCEEDED ? 'bg-status-success/10 text-status-success' : ($payment->status === \App\Models\Payment::STATUS_FAILED ? 'bg-status-danger/10 text-status-danger' : 'bg-status-warning/10 text-status-warning') }}">
                                    {{ $statuses[$payment->status] ?? $payment->status }}
                                </span>
                            </td>
                            <td data-label="{{ __('common.notes') }}" class="px-4 py-3 text-sm text-text">
                                @if ($payment->review_notes)
                                    <span class="block text-text-muted">{{ $payment->review_notes }}</span>
                                @else
                                    <span class="text-text-muted">—</span>
                                @endif
                            </td>
                            <td data-actions class="px-4 py-3 text-right text-sm">
                                @php
                                    $slipPreviewUrl = $payment->slip_path
                                        ? URL::signedRoute('files.private', ['path' => $payment->slip_path, 'preview' => 1])
                                        : null;
                                    $slipDownloadUrl = $payment->slip_path
                                        ? URL::signedRoute('files.private', ['path' => $payment->slip_path])
                                        : null;
                                @endphp
                                @if ($slipPreviewUrl)
                                    <div class="mb-3 flex flex-wrap items-center justify-end gap-2 text-xs">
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
                                @endif
                                @if ($payment->status === \App\Models\Payment::STATUS_PENDING_REVIEW)
                                    <div class="flex flex-col gap-2">
                                        <textarea rows="2" wire:model.defer="reviewNotes.{{ $payment->id }}" placeholder="{{ __('Add reviewer note (optional)') }}"
                                            class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" wire:click="reject({{ $payment->id }})" class="btn-outline text-xs">{{ __('Reject') }}</button>
                                            <button type="button" wire:click="approve({{ $payment->id }})" class="btn-primary text-xs">{{ __('Approve') }}</button>
                                        </div>
                                    </div>
                                @elseif($payment->status === \App\Models\Payment::STATUS_SUCCEEDED)
                                    <span class="text-xs text-text-muted">{{ __('Approved by') }} {{ $payment->reviewedBy?->name ?? '—' }}</span>
                                @elseif($payment->status === \App\Models\Payment::STATUS_FAILED)
                                    <span class="text-xs text-text-muted">{{ __('Rejected by') }} {{ $payment->reviewedBy?->name ?? '—' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-credit-card" title="No payments found" description="No payments match your current filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-pagination.summary :paginator="$payments" class="border-t border-border px-4 py-3" />
</div>
