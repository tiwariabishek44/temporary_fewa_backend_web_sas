<div>
    {{-- MOBILE (md:hidden): house style search + grouped list --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search')" class="mb-3" />

        <div class="am-caption">{{ trans_choice(':count type|:count types', $types->total(), ['count' => $types->total()]) }}</div>

        @if ($types->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($types as $mType)
                    @php
                        $mName = app()->getLocale() === 'ne' && $mType->name_ne ? $mType->name_ne : $mType->name_en;
                        $mFee = $mType->is_lifetime
                            ? __('membership.admin.types.lifetime_label')
                            : ($mType->default_renewal_charge > 0 ? 'NPR '.number_format((float) $mType->default_renewal_charge, 2) : __('Not set'));
                        $mSub = trim($mType->code_numeric.' · '.$mFee);
                        $mVariant = $mType->is_active ? 'success' : 'danger';
                        $mStatusLabel = $mType->is_active ? __('Active') : __('Inactive');
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.membership.types.edit', $mType)"
                        :title="$mName"
                        :subtitle="$mSub"
                        :status="$mVariant"
                        :status-label="$mStatusLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-identification-badge text-3xl"></i>
                    <p class="text-sm">{{ __('No membership types found.') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif

    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block">
    {{-- Search --}}
    <div class="admin-toolbar flex flex-wrap items-center justify-between gap-3 px-3 py-2">
        <div></div>
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search') }}"
            class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 md:w-64">
    </div>

    <div class="border-t border-border"></div>

    {{-- Filters --}}
    <div class="grid gap-3 px-3 py-2 md:grid-cols-2">
        <div class="space-y-1">
            <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('Status') }}</label>
            <x-admin.select wire:model.live.debounce.150ms="status"
                class="w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                <option value="">{{ __('All statuses') }}</option>
                <option value="active">{{ __('Active') }}</option>
                <option value="inactive">{{ __('Inactive') }}</option>
            </x-admin.select>
        </div>
    </div>

    <div class="border-t border-border"></div>

    <div wire:loading wire:target="search,status,gotoPage,previousPage,nextPage" class="flex items-center gap-2 px-3 py-2 text-xs font-medium text-text-muted">
        <svg class="h-4 w-4 animate-spin text-brand-primary" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
        </svg>
        {{ __('Loading…') }}
    </div>

    {{-- Table --}}
    <div class="overflow-x-auto">
        <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
            <thead class="bg-surface-alt text-xs font-semibold uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-4 py-3 text-left">{{ __('Code') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('Name') }}</th>
                    <th class="px-4 py-3 text-right">{{ __('Default renewal charge') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('Order') }}</th>
                    <th class="px-4 py-3 text-left">{{ __('Status') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-border">
                @forelse ($types as $type)
                    <tr class="hover:bg-surface-alt/50">
                        <td data-label="{{ __('Code') }}" class="px-4 py-3 text-sm font-semibold text-text">{{ $type->code_numeric }}</td>
                        <td data-label="{{ __('Name') }}" class="px-4 py-3 text-sm text-text">
                            <div class="font-semibold">{{ app()->getLocale() === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en }}</div>
                            <div class="text-xs text-text-muted">{{ $type->description_en }}</div>
                            @if ($type->is_lifetime)
                                <span class="mt-2 inline-flex items-center bg-brand-primary/10 px-3 py-1 text-xs font-semibold text-brand-primary">
                                    {{ __('membership.admin.types.lifetime_label') }}
                                </span>
                            @endif
                        </td>
                        <td data-label="{{ __('Default renewal charge') }}" class="px-4 py-3 text-right text-sm font-semibold text-text">
                            @if ($type->is_lifetime)
                                {{ __('membership.admin.types.lifetime_label') }}
                            @elseif ($type->default_renewal_charge > 0)
                                {{ 'NPR '.number_format((float) $type->default_renewal_charge, 2) }}
                            @else
                                {{ __('Not set') }}
                            @endif
                        </td>
                        <td data-label="{{ __('Order') }}" class="px-4 py-3 text-sm text-text">{{ $type->order_index }}</td>
                        <td data-label="{{ __('Status') }}" class="px-4 py-3 text-sm">
                            <span class="inline-flex items-center px-3 py-1 text-xs font-semibold {{ $type->is_active ? 'bg-status-success/10 text-status-success' : 'bg-status-danger/10 text-status-danger' }}">
                                {{ $type->is_active ? __('Active') : __('Inactive') }}
                            </span>
                        </td>
                        <td data-actions class="px-4 py-3 text-right text-sm">
                            <div class="flex justify-end gap-2">
                                <a href="{{ route('admin.membership.types.edit', $type) }}" class="text-brand-primary hover:underline">{{ __('Edit') }}</a>
                                <button type="button" wire:click="toggleActive({{ $type->id }})" class="text-text-muted hover:text-text">{{ $type->is_active ? __('Deactivate') : __('Activate') }}</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-admin.empty-state icon="ph-identification-badge" :title="__('No membership types found.')" description="Create your first membership type to start onboarding members." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    <div class="border-t border-border">
        <x-pagination.summary :paginator="$types" class="px-4 py-3" />
    </div>
</div>
