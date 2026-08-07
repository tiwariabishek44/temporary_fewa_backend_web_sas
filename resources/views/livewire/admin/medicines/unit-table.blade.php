<div class="relative space-y-4">
    {{-- Loading overlay shown while the table refreshes (paginate) --}}
    <div wire:loading.flex class="absolute inset-0 z-10 items-center justify-center bg-white/60">
        <svg class="h-5 w-5 animate-spin text-brand-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
        </svg>
    </div>

    {{-- MOBILE (md:hidden) --}}
    <div class="md:hidden">
        @if ($units->isNotEmpty())
            <x-admin.mobile.list>
                @foreach ($units as $mUnit)
                    <x-admin.mobile.list-row
                        :href="route('admin.medicines.units.edit', $mUnit->id)"
                        :title="$mUnit->name"
                        :status="$mUnit->is_active ? 'success' : 'muted'"
                        :status-label="$mUnit->is_active ? __('Active') : __('Inactive')" />
                @endforeach
            </x-admin.mobile.list>
        @else
            <x-admin.mobile.list>
                <div class="am-empty">
                    <i aria-hidden="true" class="ph ph-pill text-3xl"></i>
                    <p class="text-sm">{{ __('No units found') }}</p>
                </div>
            </x-admin.mobile.list>
        @endif
        <a href="{{ route('admin.medicines.units.create') }}" class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-primary">
            <i aria-hidden="true" class="ph ph-plus"></i>{{ __('New Unit') }}
        </a>
    </div>

    {{-- DESKTOP (md+): toolbar + table --}}
    <div class="hidden md:block space-y-4">
        <div class="admin-toolbar flex items-center justify-end">
            <a href="{{ route('admin.medicines.units.create') }}"
               class="inline-flex items-center gap-2 bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:bg-brand-primary-600">+ New Unit</a>
        </div>

        <div class="border border-border bg-white">
            <div class="overflow-x-auto">
                <table class="admin-table--cards min-w-full divide-y divide-border text-sm">
                    <thead class="bg-surface-alt text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="px-4 py-3 text-left">Name</th>
                            <th class="px-4 py-3 text-left">Sort</th>
                            <th class="px-4 py-3 text-left">Active</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse($units as $unit)
                            <tr class="hover:bg-surface-alt/50">
                                <td data-label="Name" class="px-4 py-3 text-text">{{ $unit->name }}</td>
                                <td data-label="Sort" class="px-4 py-3 text-text-muted">{{ $unit->sort_order }}</td>
                                <td data-label="Active" class="px-4 py-3 text-text-muted">{{ $unit->is_active ? 'Yes' : 'No' }}</td>
                                <td data-actions class="px-4 py-3 text-right">
                                    <a href="{{ route('admin.medicines.units.edit', $unit->id) }}"
                                       class="text-xs font-semibold text-brand-primary hover:underline">Edit</a>
                                    <button wire:click="delete({{ $unit->id }})" wire:confirm="Delete this unit?"
                                            class="ml-3 text-xs font-semibold text-status-danger hover:underline">Delete</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4">
                                    <x-admin.empty-state icon="ph-pill" title="No units found" description="Add a dispensing or packaging unit (Tablet, Strip, Box, ml, …)." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>{{-- /desktop --}}

    @if($units->hasPages())
        <div class="border-t border-border px-4 py-3">{{ $units->links() }}</div>
    @endif
</div>
