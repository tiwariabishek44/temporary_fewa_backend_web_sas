<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-bold text-white">Sectors</h1>
            <p class="mt-1 text-sm text-gray-400">Industry verticals tenants can belong to. Each sector exposes a curated module set.</p>
        </div>
    </div>

    {{-- Create new sector --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
        <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Create new sector</h2>
        <div class="space-y-4">
            <div class="flex flex-wrap gap-2">
                <input wire:model="newKey"
                    placeholder="key (e.g. automotive)"
                    class="w-1/4 min-w-[180px] rounded-md border border-gray-700 bg-gray-950 px-3 py-2 font-mono text-sm text-white placeholder-gray-500 focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                <input wire:model="newName"
                    placeholder="Display name"
                    class="flex-1 min-w-[200px] rounded-md border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white placeholder-gray-500 focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
                <button wire:click="createSector"
                    class="rounded-md bg-brand-primary px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-primary">
                    Add sector
                </button>
            </div>
            @include('livewire.superadmin.sectors._icon-picker', [
                'model' => 'newIcon',
                'icons' => $iconCatalog,
                'selected' => $newIcon,
            ])
        </div>
        @error('newKey') <p class="mt-2 text-sm text-status-danger">{{ $message }}</p> @enderror
        @error('newName') <p class="mt-2 text-sm text-status-danger">{{ $message }}</p> @enderror
    </div>

    {{-- Sectors table --}}
    <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
        <table class="w-full">
            <thead class="bg-gray-950 text-left text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Sector</th>
                    <th class="px-4 py-3 font-medium">Key</th>
                    <th class="px-4 py-3 font-medium">Modules</th>
                    <th class="px-4 py-3 font-medium">Tenants</th>
                    <th class="px-4 py-3 font-medium">Active</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800 text-sm">
                @forelse ($sectors as $sector)
                    <tr class="hover:bg-gray-800/40">
                        <td class="px-4 py-3 font-medium text-white">
                            <div class="flex items-center gap-2">
                                @if ($sector->icon)
                                    <i class="ph ph-{{ $sector->icon }} text-lg text-gray-400"></i>
                                @endif
                                {{ $sector->name }}
                            </div>
                        </td>
                        <td class="px-4 py-3 font-mono text-gray-400">{{ $sector->key }}</td>
                        <td class="px-4 py-3 text-gray-300">{{ $sector->module_sectors_count }}</td>
                        <td class="px-4 py-3 text-gray-300">{{ $sector->tenants_count }}</td>
                        <td class="px-4 py-3">
                            @if ($sector->is_active)
                                <span class="rounded bg-emerald-900/40 px-2 py-0.5 text-xs text-status-success">Yes</span>
                            @else
                                <span class="rounded bg-gray-800 px-2 py-0.5 text-xs text-gray-500">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('superadmin.sectors.edit', $sector) }}"
                                class="text-sm font-medium text-brand-primary transition hover:text-brand-primary">Edit</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-500">No sectors yet — add one above.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
