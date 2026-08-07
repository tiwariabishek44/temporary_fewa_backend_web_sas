<div class="flex h-full flex-col bg-gray-950 text-gray-200">
    <div class="border-b border-gray-800 p-3">
        <div class="relative">
            <i class="ph ph-magnifying-glass pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 text-sm text-gray-500"></i>
            <input
                type="search"
                wire:model.live.debounce.250ms="search"
                placeholder="Search endpoints..."
                class="w-full rounded-md border border-gray-800 bg-gray-900 py-1.5 pl-8 pr-2 text-xs text-gray-100 placeholder-gray-500 focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary"
            />
        </div>
    </div>

    <div class="scrollbar-thin flex-1 overflow-y-auto">
        @forelse ($groupedEndpoints as $tag => $endpoints)
            @php($isOpen = $expanded[$tag] ?? true)
            @php($isPinnedGroup = $tag === $pinnedGroupKey)
            <div @class([
                'border-b border-gray-800/60',
                'bg-status-warning/[0.04]' => $isPinnedGroup,
            ])>
                <button
                    type="button"
                    wire:click="toggleGroup('{{ $tag }}')"
                    @class([
                        'flex w-full items-center justify-between px-3 py-2 text-left text-[10px] font-semibold uppercase tracking-widest hover:bg-gray-900',
                        'text-status-warning' => $isPinnedGroup,
                        'text-gray-400' => ! $isPinnedGroup,
                    ])
                >
                    <span class="flex items-center gap-1.5">
                        <i @class([
                            'ph text-sm transition-transform',
                            'ph-caret-down' => $isOpen,
                            'ph-caret-right' => ! $isOpen,
                        ])></i>
                        <span>{{ $tag }}</span>
                    </span>
                    <span class="text-gray-500">{{ $endpoints->count() }}</span>
                </button>

                @if ($isOpen)
                    <ul class="pb-1">
                        @foreach ($endpoints as $endpoint)
                            @php($isPinned = isset($pinnedSet[$endpoint->id]))
                            <li class="group flex items-center pr-2">
                                <button
                                    type="button"
                                    wire:click="select({{ $endpoint->id }})"
                                    @class([
                                        'flex flex-1 items-center gap-2 px-3 py-1.5 text-left text-xs transition hover:bg-gray-900',
                                        'bg-brand-primary/15 text-brand-primary' => $selectedId === $endpoint->id,
                                        'text-gray-300' => $selectedId !== $endpoint->id,
                                    ])
                                >
                                    <span @class([
                                        'inline-block w-12 flex-shrink-0 rounded px-1 py-0.5 text-center text-[10px] font-bold',
                                        'bg-brand-primary/15 text-blue-300' => $endpoint->method === 'GET',
                                        'bg-status-success/15 text-status-success' => $endpoint->method === 'POST',
                                        'bg-status-warning/15 text-status-warning' => in_array($endpoint->method, ['PUT', 'PATCH'], true),
                                        'bg-status-danger/15 text-status-danger' => $endpoint->method === 'DELETE',
                                        'bg-gray-700/40 text-gray-300' => ! in_array($endpoint->method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true),
                                    ])>{{ $endpoint->method }}</span>
                                    <span @class([
                                        'truncate font-mono',
                                        'line-through text-gray-500' => $endpoint->is_orphaned,
                                    ])>{{ $endpoint->uri }}</span>
                                </button>
                                <button
                                    type="button"
                                    wire:click.stop="togglePin({{ $endpoint->id }})"
                                    @class([
                                        'flex-shrink-0 rounded p-1 transition',
                                        'text-status-warning hover:text-amber-200' => $isPinned,
                                        'text-gray-600 opacity-0 hover:text-status-warning group-hover:opacity-100' => ! $isPinned,
                                    ])
                                    aria-label="{{ $isPinned ? 'Unpin endpoint' : 'Pin endpoint' }}"
                                    title="{{ $isPinned ? 'Unpin' : 'Pin to favorites' }}"
                                >
                                    <i @class([
                                        'ph text-sm',
                                        'ph-fill ph-star' => $isPinned,
                                        'ph-star' => ! $isPinned,
                                    ])></i>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @empty
            <p class="p-4 text-center text-xs text-gray-500">
                No endpoints registered yet.
                <br />
                Click <span class="text-gray-300">Sync now</span> below.
            </p>
        @endforelse
    </div>

    <div class="border-t border-gray-800 p-3">
        <button
            type="button"
            wire:click="syncNow"
            wire:loading.attr="disabled"
            wire:target="syncNow"
            class="flex w-full items-center justify-center gap-1.5 rounded-md bg-brand-primary px-3 py-2 text-xs font-medium text-white transition hover:bg-brand-primary disabled:cursor-not-allowed disabled:opacity-60"
        >
            <i class="ph ph-arrows-clockwise text-sm" wire:loading.remove wire:target="syncNow"></i>
            <i class="ph ph-circle-notch animate-spin text-sm" wire:loading wire:target="syncNow"></i>
            <span wire:loading.remove wire:target="syncNow">Sync now</span>
            <span wire:loading wire:target="syncNow">Syncing...</span>
        </button>
    </div>
</div>
