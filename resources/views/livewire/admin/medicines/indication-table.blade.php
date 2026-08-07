<div class="space-y-4 p-4 md:p-4">
    {{-- MOBILE (md:hidden): house style (create handled by hub FAB) --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search')" class="mb-3" />
        @if ($indications->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($indications as $mInd)
                    <x-admin.mobile.list-row
                        :href="route('admin.medicines.indications.edit', $mInd->id)"
                        :title="$mInd->name"
                        :status="$mInd->is_active ? 'success' : 'muted'"
                        :status-label="$mInd->is_active ? __('Active') : __('Inactive')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-list-checks text-3xl"></i>
                    <p class="text-sm">{{ __('No indications found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block space-y-4">
    <div class="admin-toolbar flex flex-wrap items-center justify-between gap-3">
        <input wire:model.live.debounce.300ms="search" placeholder="Search name..."
               class="w-full max-w-sm border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        <a href="{{ route('admin.medicines.indications.create') }}"
           class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600">+ New Indication</a>
    </div>

    <div class="relative border border-border bg-white">
        <div wire:loading.flex wire:target="search,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
            <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
            </svg>
        </div>
        <div class="overflow-x-auto">
            <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                    <tr>
                        <th class="px-4 py-3 text-left">Name</th>
                        <th class="px-4 py-3 text-left">Active</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($indications as $i)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="Name" class="px-4 py-3 text-text">{{ $i->name }}</td>
                            <td data-label="Active" class="px-4 py-3 text-text-muted">{{ $i->is_active ? 'Yes' : 'No' }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                <a href="{{ route('admin.medicines.indications.edit', $i->id) }}"
                                   class="text-xs font-semibold text-brand-primary hover:underline">Edit</a>
                                <button wire:click="delete({{ $i->id }})" wire:confirm="Delete this indication?"
                                        class="ml-3 text-xs font-semibold text-status-danger hover:underline">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="px-4 py-8 text-center text-text-muted">No indications found.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    @if($indications->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $indications->links() }}</div>
    @endif
</div>
