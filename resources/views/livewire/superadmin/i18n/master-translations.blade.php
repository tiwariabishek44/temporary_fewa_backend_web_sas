<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-white">Terminology (master)</h1>
        <p class="mt-1 text-sm text-gray-400">
            Platform-wide master overrides for the bundled <code class="rounded bg-gray-800 px-1.5 py-0.5 font-mono text-gray-300">lang/&lt;locale&gt;</code> files.
            The greyed placeholder is the current file value — leave a field blank to fall back to it.
            Changes apply to every tenant when the <span class="font-mono text-gray-300">dynamic_i18n</span> flag is on.
        </p>
    </div>

    @if (session('message'))
        <div class="rounded-lg border border-indigo-800 bg-indigo-950/50 px-4 py-3 text-sm text-indigo-200">
            {{ session('message') }}
        </div>
    @endif

    {{-- Controls --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div>
                <label class="block text-xs text-gray-400">Group</label>
                <select wire:change="switchGroup($event.target.value)"
                    class="mt-1 rounded-md border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white focus:border-indigo-500 focus:outline-none">
                    @foreach ($groups as $g)
                        <option value="{{ $g }}" @selected($g === $group)>{{ $g }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs text-gray-400">Search key</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="filter keys…"
                    class="mt-1 rounded-md border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white placeholder-gray-600 focus:border-indigo-500 focus:outline-none">
            </div>
        </div>
        <button type="button" wire:click="save" wire:loading.attr="disabled"
            class="rounded-md bg-indigo-600 px-5 py-2 text-sm font-medium text-white transition hover:bg-indigo-500 disabled:opacity-50">
            Save this page
        </button>
    </div>

    {{-- Editor table --}}
    <div class="overflow-x-auto rounded-lg border border-gray-800 bg-gray-900">
        <table class="w-full min-w-[640px]">
            <thead class="bg-gray-950 text-left text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3 font-medium">Key</th>
                    @foreach ($locales as $locale)
                        <th class="px-4 py-3 font-medium">
                            {{ $languages[$locale]->name ?? strtoupper($locale) }}
                            <span class="font-mono text-gray-600">{{ $locale }}</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-800 text-sm">
                @forelse ($visibleKeys as $i => $key)
                    <tr class="align-top hover:bg-gray-800/40" wire:key="row-{{ $group }}-{{ $key }}">
                        <td class="px-4 py-3 font-mono text-xs text-gray-400">{{ $key }}</td>
                        @foreach ($locales as $locale)
                            <td class="px-4 py-3">
                                <input type="text"
                                    wire:model="values.{{ $i }}.{{ $locale }}"
                                    placeholder="{{ $fileLines[$locale][$key] ?? '' }}"
                                    class="w-full rounded border border-gray-700 bg-gray-950 px-2 py-1.5 text-sm text-white placeholder-gray-600 focus:border-indigo-500 focus:outline-none">
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($locales) + 1 }}" class="px-4 py-6 text-center text-sm text-gray-500">
                            No keys found for this group{{ trim($search) !== '' ? ' matching your search' : '' }}.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    @php $start = $totalKeys === 0 ? 0 : $page * $perPage + 1; $end = min($totalKeys, ($page + 1) * $perPage); @endphp
    <div class="flex items-center justify-between text-sm text-gray-400">
        <span>Showing {{ $start }}–{{ $end }} of {{ $totalKeys }} keys</span>
        <div class="flex gap-2">
            <button type="button" wire:click="prevPage" @disabled($page === 0)
                class="rounded border border-gray-700 px-3 py-1 text-xs hover:border-gray-500 disabled:opacity-40">Previous</button>
            <button type="button" wire:click="nextPage" @disabled($end >= $totalKeys)
                class="rounded border border-gray-700 px-3 py-1 text-xs hover:border-gray-500 disabled:opacity-40">Next</button>
        </div>
    </div>
</div>
