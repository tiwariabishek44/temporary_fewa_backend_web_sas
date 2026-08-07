<div class="space-y-4 p-4 md:p-4">
    {{-- MOBILE (md:hidden): house style --}}
    <div class="md:hidden">
        <x-admin.mobile.search wire:model.live.debounce.300ms="search" :placeholder="__('Search')" class="mb-3" />
        <label class="am-caption inline-flex items-center gap-2">
            <input type="checkbox" wire:model.live="showTrashed" class="rounded border-border"> {{ __('Show deleted') }}
        </label>
        @if ($companies->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($companies as $mCo)
                    <x-admin.mobile.list-row
                        :href="$showTrashed ? null : route('admin.medicines.companies.edit', $mCo->id)"
                        :title="$mCo->name"
                        :subtitle="$mCo->country ?: null"
                        :status="$mCo->is_active ? 'success' : 'muted'"
                        :status-label="$mCo->is_active ? __('Active') : __('Inactive')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-buildings text-3xl"></i>
                    <p class="text-sm">{{ __('No companies found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
    </div>

    {{-- DESKTOP (md+): toolbar, filters, table --}}
    <div class="hidden md:block space-y-4">
    <div class="admin-toolbar flex flex-wrap items-center gap-3">
        <input wire:model.live.debounce.300ms="search" placeholder="Search name..."
               class="w-full max-w-sm border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">

        <label class="inline-flex items-center gap-2 text-sm text-text-muted">
            <input type="checkbox" wire:model.live="showTrashed" class="rounded border-border">
            Show deleted
        </label>
    </div>

    <div class="relative border border-border bg-white">
        <div wire:loading.flex wire:target="search,showTrashed,gotoPage,nextPage,previousPage" class="absolute inset-0 z-10 items-center justify-center bg-white/60">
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
                        <th class="px-4 py-3 text-left">Country</th>
                        <th class="px-4 py-3 text-left">Active</th>
                        <th class="px-4 py-3 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border">
                    @forelse($companies as $c)
                        <tr class="hover:bg-surface-alt/50">
                            <td data-label="Name" class="px-4 py-3 text-text">{{ $c->name }}</td>
                            <td data-label="Country" class="px-4 py-3 text-text-muted">{{ $c->country ?? '—' }}</td>
                            <td data-label="Active" class="px-4 py-3 text-text-muted">{{ $c->is_active ? 'Yes' : 'No' }}</td>
                            <td data-actions class="px-4 py-3 text-right">
                                @if($showTrashed)
                                    <button wire:click="restore({{ $c->id }})" wire:confirm="Restore this company?"
                                            class="text-xs font-semibold text-brand-primary hover:underline">Restore</button>
                                @else
                                    <a href="{{ route('admin.medicines.companies.edit', $c->id) }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">Edit</a>
                                    <button wire:click="delete({{ $c->id }})" wire:confirm="Delete this company?"
                                            class="ml-3 text-xs font-semibold text-status-danger hover:underline">Delete</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <x-admin.empty-state icon="ph-buildings" title="No companies found" description="Add your first pharmaceutical company to get started." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    </div>{{-- /desktop (hidden md:block) --}}

    @if($companies->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $companies->links() }}</div>
    @endif
</div>
