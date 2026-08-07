<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">Languages</h1>
        <p class="mt-1 text-sm text-gray-400">
            The central <code class="rounded bg-gray-800 px-1.5 py-0.5 font-mono text-gray-300">languages</code> registry —
            the single source of truth for supported locales and the default (ultimate fallback) locale.
            Up to <strong>{{ $cap }}</strong> may be active at once
            (<span class="text-gray-300">{{ $activeCount }}/{{ $cap }}</span> in use).
        </p>
    </div>

    @if (session('message'))
        <div class="rounded-lg border border-indigo-800 bg-indigo-950/50 px-4 py-3 text-sm text-indigo-200">
            {{ session('message') }}
        </div>
    @endif

    {{-- Add language --}}
    <div class="rounded-lg border border-gray-800 bg-gray-900 p-4">
        <h2 class="text-sm font-semibold text-white">Add a language</h2>
        <p class="mt-1 text-xs text-gray-500">Created inactive. Activate it once its translations are ready (respecting the {{ $cap }}-language cap).</p>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-4">
            <div>
                <label class="block text-xs text-gray-400">Code</label>
                <input type="text" wire:model="newCode" placeholder="e.g. hi"
                    class="mt-1 w-full rounded-md border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white placeholder-gray-600 focus:border-indigo-500 focus:outline-none">
                @error('newCode') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs text-gray-400">Name (English)</label>
                <input type="text" wire:model="newName" placeholder="Hindi"
                    class="mt-1 w-full rounded-md border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white placeholder-gray-600 focus:border-indigo-500 focus:outline-none">
                @error('newName') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-xs text-gray-400">Native name</label>
                <input type="text" wire:model="newNativeName" placeholder="हिन्दी"
                    class="mt-1 w-full rounded-md border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white placeholder-gray-600 focus:border-indigo-500 focus:outline-none">
                @error('newNativeName') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-end">
                <button type="button" wire:click="addLanguage" wire:loading.attr="disabled"
                    class="w-full rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-indigo-500 disabled:opacity-50">
                    Add language
                </button>
            </div>
        </div>
    </div>

    {{-- Registry table --}}
    <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
        <table class="w-full">
            <thead class="bg-gray-950 text-left text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Order</th>
                    <th class="px-4 py-3 font-medium">Code</th>
                    <th class="px-4 py-3 font-medium">Name</th>
                    <th class="px-4 py-3 font-medium">Native</th>
                    <th class="px-4 py-3 font-medium">Active</th>
                    <th class="px-4 py-3 font-medium">Default</th>
                    <th class="px-4 py-3 text-right font-medium">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800 text-sm">
                @foreach ($languages as $language)
                    <tr class="hover:bg-gray-800/40" wire:key="lang-{{ $language->id }}">
                        @if ($editingId === $language->id)
                            <td class="px-4 py-3 text-gray-500">#{{ $language->sort }}</td>
                            <td class="px-4 py-3">
                                <input type="text" wire:model="editCode"
                                    class="w-20 rounded border border-gray-700 bg-gray-950 px-2 py-1 text-sm text-white focus:border-indigo-500 focus:outline-none">
                                @error('editCode') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-4 py-3">
                                <input type="text" wire:model="editName"
                                    class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1 text-sm text-white focus:border-indigo-500 focus:outline-none">
                                @error('editName') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-4 py-3">
                                <input type="text" wire:model="editNativeName"
                                    class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1 text-sm text-white focus:border-indigo-500 focus:outline-none">
                                @error('editNativeName') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-4 py-3 text-gray-500" colspan="2">Editing…</td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" wire:click="saveEdit" class="rounded bg-indigo-600 px-3 py-1 text-xs font-medium text-white hover:bg-indigo-500">Save</button>
                                <button type="button" wire:click="cancelEdit" class="rounded bg-gray-700 px-3 py-1 text-xs font-medium text-gray-200 hover:bg-gray-600">Cancel</button>
                            </td>
                        @else
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-1">
                                    <span class="text-gray-500">#{{ $language->sort }}</span>
                                    <button type="button" wire:click="moveUp({{ $language->id }})" title="Move up" class="text-gray-500 hover:text-white">
                                        <i class="ph ph-caret-up"></i>
                                    </button>
                                    <button type="button" wire:click="moveDown({{ $language->id }})" title="Move down" class="text-gray-500 hover:text-white">
                                        <i class="ph ph-caret-down"></i>
                                    </button>
                                </div>
                            </td>
                            <td class="px-4 py-3 font-mono text-white">{{ $language->code }}</td>
                            <td class="px-4 py-3 text-gray-300">{{ $language->name }}</td>
                            <td class="px-4 py-3 text-gray-300">{{ $language->native_name }}</td>
                            <td class="px-4 py-3">
                                <button type="button" wire:click="toggleActive({{ $language->id }})"
                                    class="inline-flex items-center" title="Toggle active">
                                    <span @class([
                                        'relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors',
                                        'bg-status-success' => $language->is_active,
                                        'bg-gray-700' => ! $language->is_active,
                                    ])>
                                        <span @class([
                                            'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow transition',
                                            'translate-x-5' => $language->is_active,
                                            'translate-x-0' => ! $language->is_active,
                                        ])></span>
                                    </span>
                                </button>
                            </td>
                            <td class="px-4 py-3">
                                @if ($language->is_default)
                                    <span class="inline-flex items-center gap-1 rounded bg-indigo-900/50 px-2 py-1 text-xs font-medium text-indigo-300">
                                        <i class="ph ph-star-fill"></i> Default
                                    </span>
                                @else
                                    <button type="button" wire:click="setDefault({{ $language->id }})"
                                        class="rounded border border-gray-700 px-2 py-1 text-xs text-gray-400 hover:border-indigo-500 hover:text-indigo-300 {{ $language->is_active ? '' : 'cursor-not-allowed opacity-40' }}"
                                        @disabled(! $language->is_active)>
                                        Make default
                                    </button>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" wire:click="startEdit({{ $language->id }})"
                                    class="rounded border border-gray-700 px-3 py-1 text-xs text-gray-300 hover:border-gray-500 hover:text-white">
                                    Edit
                                </button>
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
