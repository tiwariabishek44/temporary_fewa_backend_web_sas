<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search reference or donor…')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count payment|:count payments', $payments->total(), ['count' => $payments->total()]) }}</div>

        @if ($payments->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($payments as $payment)
                    @php
                        $mDonor = $payment->donation?->displayDonorName() ?? '—';
                        $mCampaign = $payment->donation?->campaign?->title_en ?? '—';
                        $mAmount = number_format((float) $payment->amount_npr, 2);
                        $mSubtitle = $mCampaign.' · NPR '.$mAmount;
                        $mVariant = match ($payment->status) {
                            \App\Models\FrPayment::STATUS_SUCCEEDED => 'success',
                            \App\Models\FrPayment::STATUS_FAILED => 'danger',
                            \App\Models\FrPayment::STATUS_REVERSED => 'warning',
                            default => 'warning', // pending_review
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mDonor"
                        :subtitle="$mSubtitle"
                        :status="$mVariant"
                        :status-label="$statuses[$payment->status] ?? ucfirst($payment->status)" />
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

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block space-y-6">
    <header class="admin-toolbar flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex items-center gap-2">
            <span wire:loading wire:target="search,status,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">{{ __('Loading…') }}</span>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search reference or donor…') }}"
                class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-72">
        </div>
    </header>

    <section class="border border-border bg-white p-4 shadow-sm">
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
        </div>
    </section>

    <section class="border border-border bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Reference') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Donor') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Campaign') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Amount (NPR)') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Submitted') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($payments as $payment)
                        <tr class="hover:bg-surface-2/60">
                            <td data-label="{{ __('Reference') }}" class="px-4 py-3 text-sm font-semibold text-text">{{ $payment->donation?->reference_no ?? '—' }}</td>
                            <td data-label="{{ __('Donor') }}" class="px-4 py-3 text-sm text-text">
                                {{ $payment->donation?->displayDonorName() ?? '—' }}
                                <div class="text-xs text-text-muted">{{ $payment->donation?->donor_email ?? '' }}</div>
                            </td>
                            <td data-label="{{ __('Campaign') }}" class="px-4 py-3 text-sm text-text">{{ $payment->donation?->campaign?->title_en ?? '—' }}</td>
                            <td data-label="{{ __('Amount (NPR)') }}" class="px-4 py-3 text-sm font-semibold text-text">{{ number_format((float) $payment->amount_npr, 2) }}</td>
                            <td data-label="{{ __('Submitted') }}" class="px-4 py-3 text-sm text-text">{{ optional($payment->submitted_at)?->toDayDateTimeString() }}</td>
                            <td data-label="{{ __('Status') }}" class="px-4 py-3 text-sm">
                                <span class="inline-flex items-center px-3 py-1 text-xs font-semibold {{ $payment->status === \App\Models\FrPayment::STATUS_SUCCEEDED ? 'bg-status-success/10 text-status-success' : ($payment->status === \App\Models\FrPayment::STATUS_FAILED ? 'bg-status-danger/10 text-status-danger' : 'bg-status-warning/10 text-status-warning') }}">
                                    {{ $statuses[$payment->status] ?? $payment->status }}
                                </span>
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
                                        <button type="button"
                                            class="inline-flex items-center gap-2 font-semibold text-brand-primary hover:underline focus:outline-none"
                                            data-document-preview-trigger
                                            data-document-preview-url="{{ $slipPreviewUrl }}"
                                            data-document-preview-download="{{ $slipDownloadUrl }}"
                                            data-document-preview-title="{{ __('View Slip') }}">
                                            {{ __('View Slip') }}
                                        </button>
                                        @if ($slipDownloadUrl)
                                            <a href="{{ $slipDownloadUrl }}" class="text-brand-primary hover:underline">{{ __('Download') }}</a>
                                        @endif
                                    </div>
                                @endif
                                @if ($payment->status === \App\Models\FrPayment::STATUS_PENDING_REVIEW)
                                    <div class="flex flex-col gap-2">
                                        <textarea rows="2" wire:model.defer="reviewNotes.{{ $payment->id }}" placeholder="{{ __('Add reviewer note (optional)') }}"
                                            class="w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"></textarea>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" wire:click="reject({{ $payment->id }})" class="btn-outline text-xs">{{ __('Reject') }}</button>
                                            <button type="button" wire:click="approve({{ $payment->id }})" class="btn-primary text-xs">{{ __('Approve') }}</button>
                                        </div>
                                    </div>
                                @elseif($payment->status === \App\Models\FrPayment::STATUS_SUCCEEDED)
                                    <span class="text-xs text-text-muted">{{ __('Approved by') }} {{ $payment->reviewedBy?->name ?? '—' }}</span>
                                @elseif($payment->status === \App\Models\FrPayment::STATUS_FAILED)
                                    <span class="text-xs text-text-muted">{{ __('Rejected by') }} {{ $payment->reviewedBy?->name ?? '—' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-credit-card" title="No payments found" description="No fundraiser payments match your current filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    </div>{{-- /desktop (hidden md:block) --}}

    <x-pagination.summary :paginator="$payments" class="border-t border-border px-4 py-3" />
</div>
