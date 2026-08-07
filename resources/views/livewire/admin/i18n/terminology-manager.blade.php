<div class="space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-text">{{ __('terminology.page.heading') }}</h1>
        <p class="mt-1 text-sm text-text-muted">{{ __('terminology.page.intro') }}</p>
    </div>

    {{-- Controls --}}
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('terminology.fields.group') }}</label>
                <x-admin.select wire:change="switchGroup($event.target.value)"
                    class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                    @foreach ($groups as $g)
                        <option value="{{ $g }}" @selected($g === $group)>{{ $g }}</option>
                    @endforeach
                </x-admin.select>
            </div>
            <div class="space-y-1">
                <label class="text-xs font-semibold uppercase tracking-wide text-text-muted">{{ __('terminology.fields.search') }}</label>
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="{{ __('terminology.fields.search_placeholder') }}"
                    class="border border-border bg-white px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
            </div>
        </div>
        <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save"
            class="inline-flex items-center gap-2 bg-brand-primary px-5 py-2.5 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none focus:ring-2 focus:ring-brand-primary/40 disabled:opacity-50">
            <span wire:loading.remove wire:target="save">{{ __('terminology.actions.save') }}</span>
            <span wire:loading wire:target="save">{{ __('common.saving') }}...</span>
        </button>
    </div>

    {{-- Editor table --}}
    <div class="overflow-x-auto border border-border bg-white shadow-sm">
        <table class="w-full min-w-[640px]">
            <thead class="border-b border-border bg-surface-muted text-left text-xs uppercase tracking-wide text-text-muted">
                <tr>
                    <th class="px-4 py-3 font-semibold">{{ __('terminology.table.key') }}</th>
                    @foreach ($locales as $locale)
                        <th class="px-4 py-3 font-semibold">
                            {{ $languages[$locale]->name ?? strtoupper($locale) }}
                            <span class="font-mono text-text-muted">{{ $locale }}</span>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-border text-sm">
                @forelse ($visibleKeys as $i => $key)
                    <tr class="align-top" wire:key="row-{{ $group }}-{{ $key }}">
                        <td class="px-4 py-3 font-mono text-xs text-text-muted">{{ $key }}</td>
                        @foreach ($locales as $locale)
                            @php $fallback = $masterLines[$locale][$key] ?? ($fileLines[$locale][$key] ?? ''); @endphp
                            <td class="px-4 py-3">
                                <input type="text"
                                    wire:model="values.{{ $i }}.{{ $locale }}"
                                    placeholder="{{ $fallback }}"
                                    class="w-full border border-border bg-white px-2 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($locales) + 1 }}" class="px-4 py-6 text-center text-sm text-text-muted">
                            {{ __('terminology.table.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Pagination --}}
    @php $start = $totalKeys === 0 ? 0 : $page * $perPage + 1; $end = min($totalKeys, ($page + 1) * $perPage); @endphp
    <div class="flex items-center justify-between text-sm text-text-muted">
        <span>{{ __('terminology.pagination.showing', ['start' => $start, 'end' => $end, 'total' => $totalKeys]) }}</span>
        <div class="flex gap-2">
            <button type="button" wire:click="prevPage" @disabled($page === 0)
                class="border border-border px-3 py-1 text-xs hover:border-brand-primary disabled:opacity-40">{{ __('common.back') }}</button>
            <button type="button" wire:click="nextPage" @disabled($end >= $totalKeys)
                class="border border-border px-3 py-1 text-xs hover:border-brand-primary disabled:opacity-40">{{ __('terminology.pagination.next') }}</button>
        </div>
    </div>
</div>
