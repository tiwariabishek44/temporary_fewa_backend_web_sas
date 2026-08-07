<div class="space-y-4 p-4 md:p-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('medicines.search_name')" class="mb-3" />
        <div class="am-caption">{{ trans_choice(':count medicine|:count medicines', $medicines->total(), ['count' => $medicines->total()]) }}</div>
        @if ($medicines->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($medicines as $mMed)
                    @php
                        $mMedSubParts = array_filter([$mMed->strength, $mMed->company?->name, $mMed->generic?->name]);
                        if (! $mMed->isComplete()) {
                            $mMedVariant = 'info';
                            $mMedLabel = __('medicines.status_incomplete');
                        } elseif ($mMed->is_active) {
                            $mMedVariant = 'success';
                            $mMedLabel = __('medicines.status_active');
                        } else {
                            $mMedVariant = 'muted';
                            $mMedLabel = __('medicines.status_inactive');
                        }
                    @endphp
                    <x-admin.mobile.list-row
                        :href="route('admin.medicines.medicines.edit', $mMed->id)"
                        :title="$mMed->name"
                        :subtitle="implode(' · ', $mMedSubParts) ?: null"
                        :status="$mMedVariant"
                        :status-label="$mMedLabel" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-pill text-3xl"></i>
                    <p class="text-sm">{{ __('medicines.no_medicines_found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block space-y-4">
    <div class="admin-toolbar flex flex-wrap items-center gap-3">
        <input wire:model.live.debounce.300ms="search" placeholder="{{ __('medicines.search_name') }}"
               class="w-full max-w-sm border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">

        <x-admin.select wire:model.live="companyId"
                class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <option value="">{{ __('medicines.all_companies') }}</option>
            @foreach($companies as $c)
                <option value="{{ $c->id }}">{{ $c->name }}</option>
            @endforeach
        </x-admin.select>

        <x-admin.select wire:model.live="genericId"
                class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <option value="">{{ __('medicines.all_generics') }}</option>
            @foreach($generics as $g)
                <option value="{{ $g->id }}">{{ $g->name }}</option>
            @endforeach
        </x-admin.select>

        {{-- Was "all forms"; the brand's unit now lives per-tier on medicine_prices. --}}
        <x-admin.select wire:model.live="unitId"
                class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            <option value="">{{ __('medicines.all_units') }}</option>
            @foreach($units as $unit)
                <option value="{{ $unit->id }}">{{ $unit->name }}</option>
            @endforeach
        </x-admin.select>
    </div>

    <div class="relative border border-border bg-white">
        <div wire:loading.flex wire:target="search,companyId,genericId,unitId,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
            <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
        </div>
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">{{ __('medicines.col_name') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.col_strength') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.col_company') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.col_generic') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.col_mrp') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.col_status') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('medicines.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($medicines as $m)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('medicines.col_name') }}" class="px-4 py-3 text-text">{{ $m->name }}</td>
                            <td data-label="{{ __('medicines.col_strength') }}" class="px-4 py-3 text-text-muted">{{ $m->strength }}</td>
                            <td data-label="{{ __('medicines.col_company') }}" class="px-4 py-3 text-text-muted">{{ $m->company?->name ?? '—' }}</td>
                            <td data-label="{{ __('medicines.col_generic') }}" class="px-4 py-3 text-text-muted">{{ $m->generic?->name ?? '—' }}</td>
                            @php
                                $mrp = $m->mrpPrice();
                            @endphp
                            <td data-label="{{ __('medicines.col_mrp') }}" class="px-4 py-3 text-text-muted">
                                @if ($mrp && $mrp->price_npr !== null)
                                    {{ number_format((float) $mrp->price_npr, 2) }}<span class="text-xs text-text-muted"> / {{ $mrp->unit?->name }}</span>
                                @else
                                    &mdash;
                                @endif
                            </td>
                            <td data-label="{{ __('medicines.col_status') }}" class="px-4 py-3">
                                @if (! $m->isComplete())
                                    <x-admin.status-badge status="draft" :label="__('medicines.status_incomplete')" />
                                @elseif ($m->is_active)
                                    <x-admin.status-badge status="active" :label="__('medicines.status_active')" />
                                @else
                                    <x-admin.status-badge status="inactive" :label="__('medicines.status_inactive')" />
                                @endif
                            </td>
                            <td data-actions class="px-4 py-3 text-right">
                                <a href="{{ route('admin.medicines.medicines.edit', $m->id) }}"
                                   class="text-xs font-semibold text-brand-primary hover:underline">{{ __('medicines.edit') }}</a>
                                <button wire:click="delete({{ $m->id }})" wire:confirm="{{ __('medicines.confirm_delete_medicine') }}"
                                        class="ml-3 text-xs font-semibold text-status-danger hover:underline">{{ __('medicines.delete') }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7">
                                <x-admin.empty-state icon="ph-pill" :title="__('medicines.no_medicines_found')" description="Try adjusting your search or add a new medicine." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    @if($medicines->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $medicines->links() }}</div>
    @endif
</div>
