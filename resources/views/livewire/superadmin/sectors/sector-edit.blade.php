<div class="space-y-6">
    <div>
        <a href="{{ route('superadmin.sectors.index') }}"
            class="inline-flex items-center gap-1 text-sm text-gray-400 transition hover:text-gray-200">
            <i class="ph ph-arrow-left text-base"></i> Sectors
        </a>
        <h1 class="mt-2 text-2xl font-bold text-white">{{ $sector->name }}</h1>
        <p class="mt-1 text-sm text-gray-400">Edit sector details and pick which modules tenants in this sector see.</p>
    </div>

    @error('module')
        <div class="rounded-lg border border-rose-800 bg-rose-900/30 px-4 py-3 text-sm text-status-danger">{{ $message }}</div>
    @enderror

    {{-- Sector form --}}
    <form wire:submit.prevent="save" class="rounded-lg border border-gray-800 bg-gray-900 p-6">
        <h2 class="mb-4 text-sm font-semibold uppercase tracking-wide text-gray-400">Sector details</h2>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <label class="block">
                <span class="text-xs font-medium uppercase tracking-wide text-gray-500">Name</span>
                <input wire:model="name"
                    class="mt-1 w-full rounded-md border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white placeholder-gray-500 focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
            </label>
            <label class="block">
                <span class="text-xs font-medium uppercase tracking-wide text-gray-500">Key</span>
                <input wire:model="key"
                    class="mt-1 w-full rounded-md border border-gray-700 bg-gray-950 px-3 py-2 font-mono text-sm text-white placeholder-gray-500 focus:border-brand-primary focus:ring-1 focus:ring-brand-primary">
            </label>
            <div class="md:col-span-2">
                @include('livewire.superadmin.sectors._icon-picker', [
                    'model' => 'icon',
                    'icons' => $iconCatalog,
                    'selected' => $icon,
                ])
            </div>
            <label class="block md:col-span-2">
                <span class="text-xs font-medium uppercase tracking-wide text-gray-500">Description</span>
                <textarea wire:model="description" rows="2"
                    class="mt-1 w-full rounded-md border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white placeholder-gray-500 focus:border-brand-primary focus:ring-1 focus:ring-brand-primary"></textarea>
            </label>
            <label class="mt-2 flex items-center gap-2 text-sm text-gray-200">
                <input type="checkbox" wire:model="is_active"
                    class="h-4 w-4 rounded border-gray-600 bg-gray-950 text-brand-primary focus:ring-brand-primary">
                Active
            </label>
        </div>

        <div class="mt-6">
            <button class="rounded-md bg-brand-primary px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-primary">
                Save changes
            </button>
        </div>
    </form>

    {{-- Modules in this sector --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900">
        <div class="flex items-center justify-between border-b border-gray-800 px-6 py-4">
            <div>
                <h2 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Modules in this sector</h2>
                <p class="mt-1 text-xs text-gray-500">Tick the modules tenants in this sector should see in their App Store.</p>
            </div>
            <span class="rounded bg-gray-800 px-2 py-0.5 text-xs text-gray-400">{{ count($attachedKeys) }} / {{ count($modules) }} selected</span>
        </div>

        <div class="grid grid-cols-1 gap-px bg-gray-800 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($modules as $module)
                @php
                    $isAttached = in_array($module->key, $attachedKeys, true);
                    $lockedTenants = $lockedTenantsByKey[$module->key] ?? [];
                    $isLocked = $lockedTenants !== [];
                    // A tenant-locked module can never be ATTACHED (toggleModule refuses),
                    // but an existing STRAY pivot row — legacy data that predates the lock —
                    // must stay detachable: SectorEdit::toggleModule() deliberately still
                    // allows the detach so superadmins can repair such data. So disable the
                    // checkbox only when there is nothing to detach.
                    $isStray = $isLocked && $isAttached;
                    $isDisabled = $isLocked && ! $isAttached;
                @endphp
                <label
                    @class([
                        'flex items-start gap-3 px-4 py-3 transition',
                        'cursor-not-allowed bg-gray-900 opacity-60' => $isDisabled,
                        'cursor-pointer bg-rose-900/20 hover:bg-rose-900/30' => $isStray,
                        'cursor-pointer bg-indigo-900/20 hover:bg-indigo-900/30' => $isAttached && ! $isLocked,
                        'cursor-pointer bg-gray-900 hover:bg-gray-800/40' => ! $isAttached && ! $isLocked,
                    ])>
                    <input type="checkbox"
                        @checked($isAttached)
                        @disabled($isDisabled)
                        @if (! $isDisabled) wire:click="toggleModule('{{ $module->key }}')" @endif
                        class="mt-0.5 h-4 w-4 rounded border-gray-600 bg-gray-950 text-brand-primary focus:ring-brand-primary disabled:cursor-not-allowed">
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="truncate text-sm font-medium text-white">{{ $module->name }}</span>
                            @if ($module->defaultInstall)
                                <span class="rounded bg-emerald-900/40 px-1.5 py-0.5 text-[10px] text-status-success" title="Tenants get this preselected by default">default</span>
                            @endif
                            @if ($isLocked)
                                <span class="rounded bg-amber-900/40 px-1.5 py-0.5 text-[10px] text-amber-300"
                                    title="Locked to specific tenant(s) via only_tenants — cannot be attached to a sector">Locked to: {{ implode(', ', $lockedTenants) }}</span>
                            @endif
                            @if ($isStray)
                                <span class="rounded bg-rose-900/40 px-1.5 py-0.5 text-[10px] text-rose-300"
                                    title="Legacy pivot row for a tenant-locked module — untick to detach it (re-attaching is refused)">stray row — untick to detach</span>
                            @endif
                        </div>
                        <div class="mt-0.5 truncate font-mono text-xs text-gray-500">{{ $module->key }}</div>
                        @if ($module->category)
                            <div class="mt-0.5 text-[11px] text-gray-500">{{ $module->category }}</div>
                        @endif
                    </div>
                </label>
            @endforeach
        </div>
    </div>
</div>
