<div class="space-y-4 p-4 md:p-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('medicines.search_name')" class="mb-3" />
        <div class="am-caption">{{ trans_choice(':count generic|:count generics', $generics->total(), ['count' => $generics->total()]) }}</div>
        @if ($generics->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($generics as $mGen)
                    <x-admin.mobile.list-row
                        :href="route('admin.medicines.generics.edit', $mGen->id)"
                        :title="$mGen->name"
                        :subtitle="$mGen->primaryTherapeutic?->name ?: null"
                        :status="$mGen->is_active ? 'success' : 'muted'"
                        :status-label="$mGen->is_active ? __('medicines.status_active') : __('medicines.status_inactive')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-flask text-3xl"></i>
                    <p class="text-sm">{{ __('medicines.no_generics_found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block space-y-4">
    <div class="admin-toolbar flex flex-wrap items-center gap-3">
        <input wire:model.live.debounce.300ms="search" placeholder="{{ __('medicines.search_name') }}"
               class="w-full max-w-sm border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">

        <div class="w-full max-w-xs">
            {{-- Empty/cleared = "All therapeutics" (no filter applied) — the
                 placeholder makes that show-all default state discoverable, and
                 the chip's "Change" control (rendered once a class is picked)
                 clears back to it. --}}
            <x-admin.combobox
                source="medicine_therapeutic"
                wire-model="therapeuticId"
                :creatable="false"
                :placeholder="__('medicines.all_therapeutics')" />
        </div>
    </div>

    <div class="relative border border-border bg-white">
        <div wire:loading.flex wire:target="search,therapeuticId,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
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
                        <th class="px-4 py-3 text-left">{{ __('medicines.col_therapeutic') }}</th>
                        <th class="px-4 py-3 text-left">{{ __('medicines.col_active') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('medicines.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($generics as $g)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="{{ __('medicines.col_name') }}" class="px-4 py-3 text-text">{{ $g->name }}</td>
                            <td data-label="{{ __('medicines.col_therapeutic') }}" class="px-4 py-3 text-text-muted">{{ $g->primaryTherapeutic?->name ?? '—' }}</td>
                            <td data-label="{{ __('medicines.col_active') }}" class="px-4 py-3 text-text-muted">{{ $g->is_active ? __('medicines.yes') : __('medicines.no') }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                <a href="{{ route('admin.medicines.generics.edit', $g->id) }}"
                                   class="text-xs font-semibold text-brand-primary hover:underline">{{ __('medicines.edit') }}</a>
                                <button wire:click="delete({{ $g->id }})" wire:confirm="{{ __('medicines.confirm_delete_generic') }}"
                                        class="ml-3 text-xs font-semibold text-status-danger hover:underline">{{ __('medicines.delete') }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <x-admin.empty-state icon="ph-flask" :title="__('medicines.no_generics_found')" description="Try adjusting your search or add a new generic." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    @if($generics->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $generics->links() }}</div>
    @endif
</div>
