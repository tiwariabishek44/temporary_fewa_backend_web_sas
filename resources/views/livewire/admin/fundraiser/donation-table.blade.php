<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search reference, donor…')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count donation|:count donations', $donations->total(), ['count' => $donations->total()]) }}</div>

        @if ($donations->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($donations as $donation)
                    @php
                        $mDonorName = $donation->displayDonorName();
                        $mCampaign = $donation->campaign?->title_en ?? '—';
                        $mAmount = number_format((float) $donation->amount_npr, 2);
                        $mSubtitle = $mCampaign.' · NPR '.$mAmount;
                        $mVariant = match ($donation->status) {
                            'confirmed' => 'success',
                            'failed', 'refunded' => 'danger',
                            'pending_review' => 'warning',
                            default => 'muted', // pending_payment
                        };
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$mDonorName"
                        :subtitle="$mSubtitle"
                        :status="$mVariant"
                        :status-label="$statuses[$donation->status] ?? ucfirst($donation->status)" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-hand-heart text-3xl"></i>
                    <p class="text-sm">{{ __('No donations found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block space-y-6">
    <header class="admin-toolbar flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div></div>
        <div class="flex items-center gap-2">
            <span wire:loading wire:target="search,status,campaignId,gotoPage,nextPage,previousPage" class="text-xs text-text-muted">{{ __('Loading…') }}</span>
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search reference, donor…') }}"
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
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Campaign') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="campaignId" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All campaigns') }}</option>
                    @foreach ($campaigns as $c)
                        <option value="{{ $c->id }}">{{ $c->title_en }}</option>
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
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Date') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($donations as $donation)
                        <tr class="hover:bg-surface-2/60">
                            <td data-label="{{ __('Reference') }}" class="px-4 py-3 text-sm font-semibold text-text">{{ $donation->reference_no }}</td>
                            <td data-label="{{ __('Donor') }}" class="px-4 py-3 text-sm text-text">
                                {{ $donation->displayDonorName() }}
                                @if ($donation->isGuest())
                                    <span class="text-[10px] font-semibold uppercase text-text-muted ml-1">{{ __('Guest') }}</span>
                                @endif
                                <div class="text-xs text-text-muted">{{ $donation->donor_email ?? '' }}</div>
                            </td>
                            <td data-label="{{ __('Campaign') }}" class="px-4 py-3 text-sm text-text">{{ $donation->campaign?->title_en ?? '—' }}</td>
                            <td data-label="{{ __('Amount (NPR)') }}" class="px-4 py-3 text-sm font-semibold text-text">{{ number_format((float) $donation->amount_npr, 2) }}</td>
                            <td data-label="{{ __('Status') }}" class="px-4 py-3 text-sm">
                                @php
                                    // Map donation statuses to status-badge keys.
                                    // 'pending_payment' = awaiting buyer action → draft (muted).
                                    // 'confirmed' = donation completed → completed (success).
                                    // 'failed' = payment rejected → rejected (danger).
                                    $badgeStatus = match ($donation->status) {
                                        'pending_payment' => 'draft',
                                        'confirmed' => 'completed',
                                        'failed' => 'rejected',
                                        default => $donation->status,
                                    };
                                @endphp
                                <x-admin.status-badge :status="$badgeStatus">
                                    {{ $statuses[$donation->status] ?? $donation->status }}
                                </x-admin.status-badge>
                            </td>
                            <td data-label="{{ __('Date') }}" class="px-4 py-3 text-sm text-text">{{ $donation->created_at->format('M d, Y H:i') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-hand-heart" title="No donations found" description="No donations match your current filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    </div>{{-- /desktop (hidden md:block) --}}

    <x-pagination.summary :paginator="$donations" class="border-t border-border px-4 py-3" />
</div>
