<div class="space-y-6">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" class="mb-3" :placeholder="__('Search by IP address…')" />

        <div class="am-caption">{{ trans_choice(':count IP|:count IPs', $blocks->total(), ['count' => $blocks->total()]) }}</div>

        @if ($blocks->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($blocks as $block)
                    @php
                        $mIsActive = is_null($block->unblocked_at) && (is_null($block->expires_at) || $block->expires_at->isFuture());
                        $mIsExpired = is_null($block->unblocked_at) && $block->expires_at?->isPast();
                        $mIsUnblocked = !is_null($block->unblocked_at);
                        if ($mIsActive) {
                            $mVariant = 'danger';
                            $mStatusLabel = __('Blocked');
                        } elseif ($mIsExpired) {
                            $mVariant = 'muted';
                            $mStatusLabel = __('Expired');
                        } else {
                            $mVariant = 'success';
                            $mStatusLabel = __('Unblocked');
                        }
                        $mReason = $block->reason === 'threshold_10' ? __('Permanent') : __('Temporary');
                        $mDate = $block->blocked_at->format('Y-m-d H:i');
                        $mSub = trim(ucfirst($block->guard).' · '.$mReason.' · '.$mDate);
                    @endphp
                    <x-admin.mobile.list-row
                        :title="$block->ip_address"
                        :subtitle="$mSub"
                        :avatar-text="'IP'"
                        :chevron="false">
                        <span class="am-status am-status--{{ $mVariant }}"><span class="am-status__dot"></span>{{ $mStatusLabel }}</span>
                        @if ($mIsActive)
                            <button type="button" wire:click="unblock({{ $block->id }})" wire:confirm="{{ __('Are you sure you want to unblock this IP?') }}"
                                class="ml-2 text-xs font-semibold text-brand-primary hover:underline">
                                {{ __('Unblock') }}
                            </button>
                        @endif
                    </x-admin.mobile.list-row>
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-shield-check text-3xl"></i>
                    <p class="text-sm">{{ __('No blocked IP addresses found.') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+) --}}
    {{-- Filters --}}
    <section class="hidden md:block border border-border bg-white p-4 shadow-sm">
        <div class="grid gap-3 sm:grid-cols-3 md:max-w-2xl">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Search IP') }}</label>
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search by IP address…') }}"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="status"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All') }}</option>
                    <option value="active">{{ __('Active') }}</option>
                    <option value="expired">{{ __('Expired') }}</option>
                    <option value="unblocked">{{ __('Unblocked') }}</option>
                </x-admin.select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Guard') }}</label>
                <x-admin.select wire:model.live.debounce.150ms="guard"
                    class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('All') }}</option>
                    <option value="admin">{{ __('Admin') }}</option>
                    <option value="web">{{ __('Web') }}</option>
                </x-admin.select>
            </div>
        </div>
        <div wire:loading wire:target="search,status,guard,gotoPage,previousPage,nextPage" class="mt-3 flex items-center gap-2 text-xs font-medium text-text-muted">
            <svg class="h-4 w-4 animate-spin text-brand-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
            </svg>
            {{ __('Loading…') }}
        </div>
    </section>

    {{-- Table --}}
    <section class="hidden md:block border border-border bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border">
                <thead class="bg-surface">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('IP Address') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Guard') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Reason') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Attempts') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Blocked At') }}</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($blocks as $block)
                        @php
                            $isActive = is_null($block->unblocked_at) && (is_null($block->expires_at) || $block->expires_at->isFuture());
                            $isExpired = is_null($block->unblocked_at) && $block->expires_at?->isPast();
                            $isUnblocked = !is_null($block->unblocked_at);
                        @endphp
                        <tr class="hover:bg-surface/60">
                            <td data-label="{{ __('IP Address') }}" class="px-4 py-3 text-sm font-mono text-text">{{ $block->ip_address }}</td>
                            <td data-label="{{ __('Guard') }}" class="px-4 py-3 text-sm">
                                <span class="inline-flex px-2 py-0.5 text-xs font-semibold {{ $block->guard === 'admin' ? 'bg-brand-primary/10 text-brand-primary' : 'bg-surface-alt text-text-muted' }}">
                                    {{ ucfirst($block->guard) }}
                                </span>
                            </td>
                            <td data-label="{{ __('Reason') }}" class="px-4 py-3 text-sm text-text">
                                @if ($block->reason === 'threshold_10')
                                    <span class="inline-flex items-center gap-1 text-status-danger font-medium">
                                        {{ __('Permanent') }}
                                    </span>
                                @else
                                    <span class="text-status-warning font-medium">{{ __('Temporary') }}</span>
                                @endif
                            </td>
                            <td data-label="{{ __('Attempts') }}" class="px-4 py-3 text-sm text-text">{{ $block->attempt_count }}</td>
                            <td data-label="{{ __('Blocked At') }}" class="px-4 py-3 text-xs text-text-muted">
                                {{ $block->blocked_at->format('Y-m-d H:i') }}
                                @if ($block->expires_at && $isActive)
                                    <div class="mt-0.5 text-status-warning">{{ __('Expires :time', ['time' => $block->expires_at->diffForHumans()]) }}</div>
                                @endif
                            </td>
                            <td data-label="{{ __('Status') }}" class="px-4 py-3 text-sm">
                                @if ($isActive)
                                    <x-admin.status-badge status="rejected" :label="__('Blocked')" />
                                @elseif ($isExpired)
                                    <x-admin.status-badge status="expired" :label="__('Expired')" />
                                @elseif ($isUnblocked)
                                    <x-admin.status-badge status="active" :label="__('Unblocked')" />
                                    @if ($block->unblockedByAdmin)
                                        <div class="mt-0.5 text-xs text-text-muted">{{ __('by :name', ['name' => $block->unblockedByAdmin->name]) }}</div>
                                    @endif
                                @endif
                            </td>
                            <td data-actions class="px-4 py-3 text-right text-sm">
                                @if ($isActive)
                                    <button type="button" wire:click="unblock({{ $block->id }})" wire:confirm="{{ __('Are you sure you want to unblock this IP?') }}"
                                        class="text-brand-primary hover:underline">
                                        {{ __('Unblock') }}
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-shield-check" :title="__('No blocked IP addresses found.')" description="No IP addresses are currently blocked." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    @if ($blocks->hasPages())
        <div class="border-t border-border px-4 py-3">
            {{ $blocks->links() }}
        </div>
    @endif
</div>
