<div>
    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('payments.admin.search_placeholder')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count method|:count methods', $methods->total(), ['count' => $methods->total()]) }}</div>

        @if ($methods->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($methods as $mMethod)
                    @php
                        $mSub = trim(__('payments.admin.driver_labels.'.$mMethod->driver).' · '.$mMethod->code);
                        $mVariant = $mMethod->is_active ? 'success' : 'danger';
                        $mStatusLabel = $mMethod->is_active ? __('payments.admin.active_badge') : __('payments.admin.inactive_badge');
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.payments.methods.edit', $mMethod)"
                        :title="$mMethod->name_en"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="$mStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-credit-card text-3xl"></i>
                    <p class="text-sm">{{ __('payments.admin.empty_state') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): filters + table --}}
    <div class="hidden md:block border-t-0 border border-border bg-white p-6 shadow-sm">
        <div class="grid gap-4 md:grid-cols-2">
            <div>
                <label for="search" class="text-sm font-medium text-text">{{ __('payments.admin.search_label') }}</label>
                <input id="search" type="text" wire:model.live.debounce.300ms="search"
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    placeholder="{{ __('payments.admin.search_placeholder') }}">
            </div>
            <div>
                <label for="status" class="text-sm font-medium text-text">{{ __('payments.admin.status_filter') }}</label>
                <x-admin.select id="status" wire:model="status"
                    class="mt-1 w-full border border-border px-4 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    <option value="">{{ __('payments.admin.status_all') }}</option>
                    <option value="active">{{ __('payments.admin.status_active') }}</option>
                    <option value="inactive">{{ __('payments.admin.status_inactive') }}</option>
                </x-admin.select>
            </div>
        </div>

        <div wire:loading.delay class="flex items-center gap-2 py-2 text-xs text-text-muted">
            <i class="ph ph-circle-notch animate-spin"></i>
            {{ __('Loading…') }}
        </div>
        <div class="mt-6 overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border">
                <thead>
                    <tr class="text-left text-xs font-semibold uppercase tracking-wide text-text-muted">
                        <th class="px-4 py-3">{{ __('payments.admin.table.name') }}</th>
                        <th class="px-4 py-3">{{ __('payments.admin.table.code') }}</th>
                        <th class="px-4 py-3">{{ __('payments.admin.table.driver') }}</th>
                        <th class="px-4 py-3">{{ __('payments.admin.table.status') }}</th>
                        <th class="px-4 py-3">{{ __('payments.admin.table.updated') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('payments.admin.table.actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse ($methods as $method)
                        <tr class="text-sm text-text">
                            <td data-label="{{ __('payments.admin.table.name') }}" class="px-4 py-3">
                                <div class="font-medium">{{ $method->name_en }}</div>
                                <div class="text-xs text-text-muted">{{ $method->name_ne ?? __('payments.admin.no_ne_label') }}</div>
                            </td>
                            <td data-label="{{ __('payments.admin.table.code') }}" class="px-4 py-3 text-xs font-mono text-text-muted">{{ $method->code }}</td>
                            <td data-label="{{ __('payments.admin.table.driver') }}" class="px-4 py-3">
                                <span class="inline-flex items-center gap-2 bg-surface px-2 py-1 text-xs font-semibold text-text-muted">
                                    <x-icon name="credit-card" class="h-3 w-3" />
                                    {{ __('payments.admin.driver_labels.'.$method->driver) }}
                                </span>
                            </td>
                            <td data-label="{{ __('payments.admin.table.status') }}" class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex items-center px-2 py-1 text-xs font-semibold {{ $method->is_active ? 'bg-status-success/10 text-status-success' : 'bg-status-danger/10 text-status-danger' }}">
                                        {{ $method->is_active ? __('payments.admin.active_badge') : __('payments.admin.inactive_badge') }}
                                    </span>
                                    @if ($method->is_default)
                                        <span class="inline-flex items-center bg-brand-primary/10 px-2 py-1 text-xs font-semibold text-brand-primary">
                                            {{ __('payments.admin.default_badge') }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td data-label="{{ __('payments.admin.table.updated') }}" class="px-4 py-3 text-xs text-text-muted">{{ optional($method->updated_at)->diffForHumans() }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                <div class="inline-flex items-center gap-4">
                                    <a href="{{ route('admin.payments.methods.edit', $method) }}" class="text-sm font-semibold text-brand-primary hover:underline">
                                        {{ __('payments.admin.edit_action') }}
                                    </a>
                                    <button type="button" wire:click="toggleActive({{ $method->id }})" class="text-sm font-semibold text-text-muted hover:text-text">
                                        {{ $method->is_active ? __('payments.admin.disable_action') : __('payments.admin.enable_action') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-admin.empty-state icon="ph-credit-card" :title="__('payments.admin.empty_state')" description="Configure a payment method to start accepting payments." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    </div>

    <x-pagination.summary :paginator="$methods" class="mt-6" />
</div>
