<div class="space-y-6">
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-2xl font-semibold text-white">{{ $editing ? 'Edit template' : 'New template' }}</h1>
            <p class="text-sm text-gray-400">Choose which seeders run when this template is applied to a new tenant.</p>
        </div>
        <a href="{{ route('superadmin.templates.index') }}" class="text-sm text-gray-400 hover:text-white">← Back to templates</a>
    </div>

    <form wire:submit.prevent="save" class="space-y-6">
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div>
                    <label class="block text-xs font-medium text-gray-400" for="name">Name</label>
                    <input id="name" type="text" wire:model="name"
                        class="mt-1 w-full rounded border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-100 focus:border-brand-primary focus:outline-none" />
                    @error('name') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="block text-xs font-medium text-gray-400" for="description">Description</label>
                    <input id="description" type="text" wire:model="description"
                        class="mt-1 w-full rounded border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-100 focus:border-brand-primary focus:outline-none" />
                    @error('description') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div class="md:col-span-2">
                    <label class="inline-flex items-center gap-2 text-sm text-gray-300">
                        <input type="checkbox" wire:model="is_default" class="rounded border-gray-700 bg-gray-800 text-brand-primary" />
                        Use as the default template for new tenants
                    </label>
                </div>
            </div>
        </div>

        <div class="rounded-lg border border-gray-800 bg-gray-900 p-5">
            <h3 class="text-sm font-semibold text-white">Seeders</h3>
            <p class="mt-1 text-xs text-gray-400">Selected seeders run in the order shown here. Seeders not present in your codebase are skipped automatically.</p>

            <div class="mt-3 space-y-2">
                @foreach ($availableSeeders as $seederClass)
                    @php $isDefaultSeeder = in_array($seederClass, $defaultSeederList, true); @endphp
                    <label class="flex items-center gap-3 rounded border border-gray-800 bg-gray-950 px-3 py-2 text-sm text-gray-300">
                        <input type="checkbox" wire:model="selectedSeeders" value="{{ $seederClass }}"
                            class="rounded border-gray-700 bg-gray-800 text-brand-primary" />
                        <span class="font-mono text-xs">{{ class_basename($seederClass) }}</span>
                        @if ($isDefaultSeeder)
                            <span class="ml-auto rounded-full border border-gray-700 bg-gray-800 px-2 py-0.5 text-[10px] uppercase tracking-wide text-gray-400">core</span>
                        @endif
                    </label>
                @endforeach
            </div>
            @error('selectedSeeders.*') <p class="mt-2 text-xs text-status-danger">{{ $message }}</p> @enderror
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('superadmin.templates.index') }}" class="text-sm text-gray-400 hover:text-white">Cancel</a>
            <button type="submit" class="rounded-lg bg-brand-primary px-4 py-2 text-sm font-medium text-white transition hover:bg-brand-primary">
                Save template
            </button>
        </div>
    </form>
</div>
