<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3 border border-border bg-white px-4 py-3 shadow-sm">
        <div>
            <h2 class="text-base font-semibold text-text">{{ __('Menu Builder') }}</h2>
            <p class="text-xs text-text-muted">{{ __('Drag to reorder, move between Navbar and Footer, or drop into a dropdown.') }}</p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" wire:click="openAddForm('page')"
                class="inline-flex items-center gap-1.5 border border-border bg-white px-3 py-1.5 text-xs font-medium text-text transition hover:border-brand-primary hover:text-brand-primary">
                + {{ __('Add Page') }}
            </button>
            <button type="button" wire:click="openAddForm('link')"
                class="inline-flex items-center gap-1.5 border border-border bg-white px-3 py-1.5 text-xs font-medium text-text transition hover:border-brand-primary hover:text-brand-primary">
                + {{ __('Add Link') }}
            </button>
            <button type="button" wire:click="openAddForm('dropdown')"
                class="inline-flex items-center gap-1.5 border border-border bg-white px-3 py-1.5 text-xs font-medium text-text transition hover:border-brand-primary hover:text-brand-primary">
                + {{ __('Add Dropdown') }}
            </button>
            <button type="button" wire:click="save"
                class="inline-flex items-center gap-1.5 bg-brand-primary px-4 py-1.5 text-xs font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none"
                wire:loading.attr="disabled">
                <span wire:loading.remove wire:target="save">{{ __('Save Menu') }}</span>
                <span wire:loading wire:target="save">{{ __('Saving…') }}</span>
            </button>
        </div>
    </div>

    {{-- Add-node form panel --}}
    @if ($addType === 'page')
        <div class="border border-brand-primary/40 bg-white px-4 py-4 shadow-sm">
            <h3 class="mb-3 text-sm font-semibold text-text">{{ __('Add Page Node') }}</h3>
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('Page') }}</label>
                    <x-admin.select wire:model="addPageKey" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none">
                        <option value="">{{ __('Select a page…') }}</option>
                        @foreach ($knownPages as $page)
                            <option value="{{ $page['page_key'] }}">
                                {{ $page['label_en'] }}
                                @if ($page['module'] && !($modules[$page['module']] ?? false))
                                    ({{ __('module off') }})
                                @endif
                            </option>
                        @endforeach
                    </x-admin.select>
                    @error('addPageKey') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('Placement') }}</label>
                    <x-admin.select wire:model="addPlacement" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none">
                        <option value="navbar">{{ __('Navbar') }}</option>
                        <option value="footer">{{ __('cms.menu_placement_footer') }}</option>
                    </x-admin.select>
                </div>
            </div>
            <div class="mt-3 flex gap-2">
                <button type="button" wire:click="addPageNode" class="bg-brand-primary px-4 py-1.5 text-xs font-medium text-white hover:bg-brand-primary-hover">{{ __('Add') }}</button>
                <button type="button" wire:click="cancelAddForm" class="border border-border px-4 py-1.5 text-xs font-medium text-text hover:border-brand-primary hover:text-brand-primary">{{ __('Cancel') }}</button>
            </div>
        </div>
    @elseif ($addType === 'link')
        <div class="border border-brand-primary/40 bg-white px-4 py-4 shadow-sm">
            <h3 class="mb-3 text-sm font-semibold text-text">{{ __('Add Custom Link') }}</h3>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('Label (EN)') }}</label>
                    <input type="text" wire:model="addLinkLabelEn" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none" placeholder="{{ __('Link label (English)') }}">
                    @error('addLinkLabelEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('Label (NE)') }}</label>
                    <input type="text" wire:model="addLinkLabelNe" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none" placeholder="{{ __('Link label (Nepali)') }}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('URL') }}</label>
                    <input type="url" wire:model="addLinkUrl" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none" placeholder="https://…">
                    @error('addLinkUrl') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('Placement') }}</label>
                    <x-admin.select wire:model="addPlacement" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none">
                        <option value="navbar">{{ __('Navbar') }}</option>
                        <option value="footer">{{ __('cms.menu_placement_footer') }}</option>
                    </x-admin.select>
                </div>
            </div>
            <div class="mt-2">
                <label class="inline-flex items-center gap-2 text-xs text-text">
                    <input type="checkbox" wire:model="addLinkOpenInNew" class="h-3.5 w-3.5 rounded border-border text-brand-primary">
                    {{ __('Open in new tab') }}
                </label>
            </div>
            <div class="mt-3 flex gap-2">
                <button type="button" wire:click="addLinkNode" class="bg-brand-primary px-4 py-1.5 text-xs font-medium text-white hover:bg-brand-primary-hover">{{ __('Add') }}</button>
                <button type="button" wire:click="cancelAddForm" class="border border-border px-4 py-1.5 text-xs font-medium text-text hover:border-brand-primary hover:text-brand-primary">{{ __('Cancel') }}</button>
            </div>
        </div>
    @elseif ($addType === 'dropdown')
        <div class="border border-brand-primary/40 bg-white px-4 py-4 shadow-sm">
            <h3 class="mb-3 text-sm font-semibold text-text">{{ __('Add Dropdown') }}</h3>
            <div class="grid gap-3 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('Label (EN)') }}</label>
                    <input type="text" wire:model="addDropdownLabelEn" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none" placeholder="{{ __('Dropdown label (English)') }}">
                    @error('addDropdownLabelEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('Label (NE)') }}</label>
                    <input type="text" wire:model="addDropdownLabelNe" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none" placeholder="{{ __('Dropdown label (Nepali)') }}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-text">{{ __('Placement') }}</label>
                    <x-admin.select wire:model="addPlacement" class="w-full border border-border bg-white px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none">
                        <option value="navbar">{{ __('Navbar') }}</option>
                        <option value="footer">{{ __('cms.menu_placement_footer') }}</option>
                    </x-admin.select>
                </div>
            </div>
            <div class="mt-3 flex gap-2">
                <button type="button" wire:click="addDropdownNode" class="bg-brand-primary px-4 py-1.5 text-xs font-medium text-white hover:bg-brand-primary-hover">{{ __('Add') }}</button>
                <button type="button" wire:click="cancelAddForm" class="border border-border px-4 py-1.5 text-xs font-medium text-text hover:border-brand-primary hover:text-brand-primary">{{ __('Cancel') }}</button>
            </div>
        </div>
    @endif

    {{-- Drag-and-drop zones --}}
    @php
        $flatIndex = [];
        foreach ($nodes as $i => $n) {
            $flatIndex[$n['id']] = $i;
        }
        $dropdowns = collect($nodes)->filter(fn ($n) => ($n['type'] ?? '') === 'dropdown')->values();
        $zones = ['navbar' => __('Navbar'), 'footer' => __('cms.menu_placement_footer')];
    @endphp

    <div data-menu-dnd-root class="space-y-6">
        @foreach ($zones as $zoneKey => $zoneLabel)
            @php
                $zoneNodes = collect($nodes)->filter(fn ($n) => ($n['placement'] ?? 'navbar') === $zoneKey)->values();
            @endphp
            <section class="border border-border bg-white shadow-sm">
                <div class="flex items-center justify-between border-b border-border px-4 py-2.5">
                    <h3 class="text-sm font-semibold text-text">{{ $zoneLabel }}</h3>
                    <span class="text-xs text-text-muted">{{ $zoneNodes->count() }} {{ __('items') }}</span>
                </div>

                <div data-sortable="zone" data-zone="{{ $zoneKey }}" class="min-h-[3.5rem] divide-y divide-border">
                    @forelse ($zoneNodes as $node)
                        @php $index = $flatIndex[$node['id']]; @endphp
                        <div data-node-id="{{ $node['id'] }}" data-node-type="{{ $node['type'] }}"
                            wire:key="node-{{ $node['id'] }}" class="bg-white px-4 py-3 transition-[box-shadow,border-color] data-[nest-target=true]:border-l-4 data-[nest-target=true]:border-brand-primary data-[nest-target=true]:bg-brand-primary/5">
                            {{-- Top-level node row --}}
                            <div class="flex items-center gap-3">
                                {{-- Drag handle --}}
                                <button type="button" data-drag-handle
                                    aria-label="{{ __('Drag to reorder or move') }}"
                                    title="{{ __('Drag to reorder or move') }}"
                                    class="shrink-0 cursor-grab text-text-muted hover:text-brand-primary active:cursor-grabbing">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-4" aria-hidden="true">
                                        <path d="M6 4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM6 8a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM5 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM12 4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM11 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM12 12a1 1 0 1 1-2 0 1 1 0 0 1 2 0Z" />
                                    </svg>
                                </button>

                                {{-- Reorder (keyboard/no-JS fallback) --}}
                                <div class="flex shrink-0 flex-col">
                                    <button type="button" wire:click="moveUp({{ $index }})"
                                        @if ($index === 0) disabled @endif
                                        aria-label="{{ __('Move up') }}"
                                        class="text-text-muted hover:text-brand-primary disabled:cursor-not-allowed disabled:opacity-30">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-3.5" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M11.78 9.78a.75.75 0 0 1-1.06 0L8 7.06 5.28 9.78a.75.75 0 0 1-1.06-1.06l3.25-3.25a.75.75 0 0 1 1.06 0l3.25 3.25a.75.75 0 0 1 0 1.06Z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                    <button type="button" wire:click="moveDown({{ $index }})"
                                        @if ($index === count($nodes) - 1) disabled @endif
                                        aria-label="{{ __('Move down') }}"
                                        class="text-text-muted hover:text-brand-primary disabled:cursor-not-allowed disabled:opacity-30">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-3.5" aria-hidden="true">
                                            <path fill-rule="evenodd" d="M4.22 6.22a.75.75 0 0 1 1.06 0L8 8.94l2.72-2.72a.75.75 0 1 1 1.06 1.06l-3.25 3.25a.75.75 0 0 1-1.06 0L4.22 7.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                        </svg>
                                    </button>
                                </div>

                                {{-- Type badge --}}
                                <span class="shrink-0 px-1.5 py-0.5 text-[10px] font-semibold uppercase tracking-wide
                                    @if ($node['type'] === 'page') bg-brand-primary/10 text-brand-primary
                                    @elseif ($node['type'] === 'link') bg-brand-secondary/10 text-brand-secondary
                                    @else bg-status-warning/10 text-status-warning @endif">
                                    {{ $node['type'] }}
                                </span>

                                {{-- Label --}}
                                @if ($editingId === $node['id'])
                                    <div class="flex flex-1 flex-wrap items-center gap-2">
                                        <input type="text" wire:model="editLabelEn" class="w-36 border border-brand-primary/60 px-2 py-1 text-sm text-text focus:border-brand-primary focus:outline-none" placeholder="EN">
                                        <input type="text" wire:model="editLabelNe" class="w-36 border border-border px-2 py-1 text-sm text-text focus:border-brand-primary focus:outline-none" placeholder="NE">
                                        @if ($node['type'] === 'link')
                                            <input type="url" wire:model="editUrl" class="w-48 border border-border px-2 py-1 text-sm text-text focus:border-brand-primary focus:outline-none" placeholder="https://…">
                                            <label class="inline-flex items-center gap-1 text-xs text-text-muted">
                                                <input type="checkbox" wire:model="editOpenInNew" class="h-3 w-3 rounded border-border text-brand-primary">
                                                {{ __('new tab') }}
                                            </label>
                                        @endif
                                        <x-admin.select wire:model="editPlacement" class="border border-border px-2 py-1 text-xs text-text focus:border-brand-primary focus:outline-none">
                                            <option value="navbar">{{ __('Navbar') }}</option>
                                            <option value="footer">{{ __('cms.menu_placement_footer') }}</option>
                                        </x-admin.select>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1">
                                        <button type="button" wire:click="saveEdit" class="bg-brand-primary px-3 py-1 text-xs font-medium text-white hover:bg-brand-primary-hover">{{ __('Save') }}</button>
                                        <button type="button" wire:click="cancelEdit" class="border border-border px-3 py-1 text-xs font-medium text-text hover:text-brand-primary">{{ __('Cancel') }}</button>
                                    </div>
                                @else
                                    <span class="flex-1 text-sm font-medium text-text">
                                        {{ $node['label_en'] }}
                                        @if ($node['label_ne'])
                                            <span class="ml-1 text-xs text-text-muted">/ {{ $node['label_ne'] }}</span>
                                        @endif
                                        @if ($node['type'] === 'link')
                                            <span class="ml-2 text-xs text-text-muted">{{ $node['url'] }}</span>
                                        @endif
                                        @if ($node['type'] === 'page' && isset($node['module']) && $node['module'] && !($modules[$node['module']] ?? false))
                                            <span class="ml-1 rounded-full bg-status-danger/10 px-1.5 py-0.5 text-[10px] text-status-danger">{{ __('module off') }}</span>
                                        @endif
                                    </span>

                                    {{-- Placement toggle (no-JS fallback) --}}
                                    <div class="flex shrink-0 overflow-hidden rounded-full border border-border text-[10px] font-semibold">
                                        <button type="button" wire:click="setPlacement('{{ $node['id'] }}', 'navbar')"
                                            class="px-2 py-0.5 transition {{ $node['placement'] === 'navbar' ? 'bg-brand-primary text-white' : 'bg-white text-text-muted hover:text-brand-primary' }}">
                                            {{ __('cms.menu_placement_nav') }}
                                        </button>
                                        <button type="button" wire:click="setPlacement('{{ $node['id'] }}', 'footer')"
                                            class="px-2 py-0.5 transition {{ $node['placement'] === 'footer' ? 'bg-brand-primary text-white' : 'bg-white text-text-muted hover:text-brand-primary' }}">
                                            {{ __('Ftr') }}
                                        </button>
                                    </div>

                                    {{-- Visible toggle --}}
                                    <button type="button" wire:click="toggleVisible('{{ $node['id'] }}')"
                                        aria-label="{{ $node['visible'] ? __('Hide') : __('Show') }}"
                                        title="{{ $node['visible'] ? __('Hide') : __('Show') }}"
                                        class="shrink-0 text-text-muted hover:text-brand-primary {{ $node['visible'] ? '' : 'opacity-40' }}">
                                        @if ($node['visible'])
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="size-4" aria-hidden="true"><path d="M10 12.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z" /><path fill-rule="evenodd" d="M.664 10.59a1.651 1.651 0 0 1 0-1.186A10.004 10.004 0 0 1 10 3c4.257 0 7.893 2.66 9.336 6.41.147.381.146.804 0 1.186A10.004 10.004 0 0 1 10 17c-4.257 0-7.893-2.66-9.336-6.41ZM14 10a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z" clip-rule="evenodd" /></svg>
                                        @else
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="size-4" aria-hidden="true"><path fill-rule="evenodd" d="M3.28 2.22a.75.75 0 0 0-1.06 1.06l14.5 14.5a.75.75 0 1 0 1.06-1.06l-1.745-1.745a10.029 10.029 0 0 0 3.3-4.38 1.651 1.651 0 0 0 0-1.185A10.004 10.004 0 0 0 9.999 3a9.956 9.956 0 0 0-4.744 1.194L3.28 2.22ZM7.752 6.69l1.092 1.092a2.5 2.5 0 0 1 3.374 3.373l1.091 1.092a4 4 0 0 0-5.557-5.557Z" clip-rule="evenodd" /><path d="m10.748 13.93 2.523 2.523a10.003 10.003 0 0 1-3.27.547c-4.258 0-7.894-2.66-9.337-6.41a1.651 1.651 0 0 1 0-1.186A10.007 10.007 0 0 1 2.839 6.02L6.07 9.252a4 4 0 0 0 4.678 4.678Z" /></svg>
                                        @endif
                                    </button>

                                    {{-- Edit --}}
                                    <button type="button" wire:click="startEdit('{{ $node['id'] }}')"
                                        aria-label="{{ __('common.edit') }}"
                                        class="shrink-0 text-text-muted hover:text-brand-primary">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="size-4" aria-hidden="true"><path d="m5.433 13.917 1.262-3.155A4 4 0 0 1 7.58 9.42l6.92-6.918a2.121 2.121 0 0 1 3 3l-6.92 6.918c-.383.383-.84.685-1.343.886l-3.154 1.262a.5.5 0 0 1-.65-.65Z" /><path d="M3.5 5.75c0-.69.56-1.25 1.25-1.25H10A.75.75 0 0 0 10 3H4.75A2.75 2.75 0 0 0 2 5.75v9.5A2.75 2.75 0 0 0 4.75 18h9.5A2.75 2.75 0 0 0 17 15.25V10a.75.75 0 0 0-1.5 0v5.25c0 .69-.56 1.25-1.25 1.25h-9.5c-.69 0-1.25-.56-1.25-1.25v-9.5Z" /></svg>
                                    </button>

                                    {{-- Delete --}}
                                    <button type="button" wire:click="deleteNode('{{ $node['id'] }}')"
                                        wire:confirm="{{ __('Delete this node?') }}"
                                        aria-label="{{ __('common.delete') }}"
                                        class="shrink-0 text-text-muted hover:text-status-danger">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" class="size-4" aria-hidden="true"><path fill-rule="evenodd" d="M8.75 1A2.75 2.75 0 0 0 6 3.75v.443c-.795.077-1.584.176-2.365.298a.75.75 0 1 0 .23 1.482l.149-.022.841 10.518A2.75 2.75 0 0 0 7.596 19h4.807a2.75 2.75 0 0 0 2.742-2.53l.841-10.52.149.023a.75.75 0 0 0 .23-1.482A41.03 41.03 0 0 0 14 4.193V3.75A2.75 2.75 0 0 0 11.25 1h-2.5ZM10 4c.84 0 1.673.025 2.5.075V3.75c0-.69-.56-1.25-1.25-1.25h-2.5c-.69 0-1.25.56-1.25 1.25v.325C8.327 4.025 9.16 4 10 4ZM8.58 7.72a.75.75 0 0 0-1.5.06l.3 7.5a.75.75 0 1 0 1.5-.06l-.3-7.5Zm4.34.06a.75.75 0 1 0-1.5-.06l-.3 7.5a.75.75 0 1 0 1.5.06l.3-7.5Z" clip-rule="evenodd" /></svg>
                                    </button>
                                @endif
                            </div>

                            {{-- Dropdown edit expansion: attach existing items + manual-add child link --}}
                            @if ($editingId === $node['id'] && $node['type'] === 'dropdown')
                                <div class="ml-10 mt-3 space-y-4 border-l-2 border-brand-primary/30 pl-4">
                                    {{-- Currently attached --}}
                                    <div>
                                        <p class="mb-1.5 text-xs font-semibold text-text">{{ __('Children of this dropdown') }}</p>
                                        @if (count($attachableCurrent) === 0)
                                            <p class="text-xs text-text-muted">{{ __('No children yet. Tick items below to attach or add a custom link.') }}</p>
                                        @else
                                            <div class="grid gap-1.5 sm:grid-cols-2 lg:grid-cols-3">
                                                @foreach ($attachableCurrent as $row)
                                                    <label class="flex items-center gap-2 border border-border bg-surface/40 px-2 py-1.5 text-xs text-text hover:border-brand-primary/60">
                                                        <input type="checkbox"
                                                            value="{{ $row['id'] }}"
                                                            wire:model="editChildIds"
                                                            class="h-3.5 w-3.5 rounded border-border text-brand-primary">
                                                        <span class="bg-brand-{{ $row['type'] === 'page' ? 'primary' : 'secondary' }}/10 px-1 py-0.5 text-[10px] font-semibold uppercase text-brand-{{ $row['type'] === 'page' ? 'primary' : 'secondary' }}">{{ $row['type'] }}</span>
                                                        <span class="truncate">{{ $row['label'] }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            <p class="mt-1 text-[11px] text-text-muted">{{ __('Untick to remove from this dropdown (item goes back to the top level).') }}</p>
                                        @endif
                                    </div>

                                    {{-- Candidates to attach --}}
                                    @if (count($attachableCandidates) > 0)
                                        <div>
                                            <p class="mb-1.5 text-xs font-semibold text-text">{{ __('Attach existing items') }}</p>
                                            <div class="grid gap-1.5 sm:grid-cols-2 lg:grid-cols-3">
                                                @foreach ($attachableCandidates as $row)
                                                    <label class="flex items-center gap-2 border border-border bg-white px-2 py-1.5 text-xs text-text hover:border-brand-primary/60">
                                                        <input type="checkbox"
                                                            value="{{ $row['id'] }}"
                                                            wire:model="editChildIds"
                                                            class="h-3.5 w-3.5 rounded border-border text-brand-primary">
                                                        <span class="bg-brand-{{ $row['type'] === 'page' ? 'primary' : 'secondary' }}/10 px-1 py-0.5 text-[10px] font-semibold uppercase text-brand-{{ $row['type'] === 'page' ? 'primary' : 'secondary' }}">{{ $row['type'] }}</span>
                                                        <span class="truncate">{{ $row['label'] }}</span>
                                                        <span class="ml-auto text-[10px] text-text-muted">{{ $row['origin'] }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            <p class="mt-1 text-[11px] text-text-muted">{{ __('Changes apply when you press Save.') }}</p>
                                        </div>
                                    @endif

                                    {{-- Manual-add link --}}
                                    <div class="border-t border-border pt-3">
                                        <p class="mb-1.5 text-xs font-semibold text-text">{{ __('Or add a custom link as a child') }}</p>
                                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                                            <div>
                                                <input type="text" wire:model="editNewChildLabelEn" class="w-full border border-border bg-white px-2 py-1.5 text-xs text-text focus:border-brand-primary focus:outline-none" placeholder="{{ __('Label (EN)') }}">
                                                @error('editNewChildLabelEn') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                                            </div>
                                            <div>
                                                <input type="text" wire:model="editNewChildLabelNe" class="w-full border border-border bg-white px-2 py-1.5 text-xs text-text focus:border-brand-primary focus:outline-none" placeholder="{{ __('Label (NE)') }}">
                                            </div>
                                            <div>
                                                <input type="url" wire:model="editNewChildUrl" class="w-full border border-border bg-white px-2 py-1.5 text-xs text-text focus:border-brand-primary focus:outline-none" placeholder="https://…">
                                                @error('editNewChildUrl') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                                            </div>
                                            <div class="flex items-center gap-2">
                                                <label class="inline-flex items-center gap-1 text-[11px] text-text-muted">
                                                    <input type="checkbox" wire:model="editNewChildOpenInNew" class="h-3 w-3 rounded border-border text-brand-primary">
                                                    {{ __('new tab') }}
                                                </label>
                                                <button type="button" wire:click="addManualChildLink"
                                                    class="ml-auto border border-brand-primary px-3 py-1.5 text-xs font-medium text-brand-primary hover:bg-brand-primary hover:text-white">
                                                    + {{ __('Add child link') }}
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif

                            {{-- Dropdown children (nested drop zone) --}}
                            @if ($node['type'] === 'dropdown')
                                <div data-sortable="children" data-children-of="{{ $node['id'] }}"
                                    class="ml-10 mt-2 min-h-[2rem] space-y-1 border-l-2 border-brand-primary/20 pl-4">
                                    @forelse ($node['children'] ?? [] as $ci => $child)
                                        <div data-node-id="{{ $child['id'] }}" data-node-type="{{ $child['type'] }}"
                                            wire:key="child-{{ $node['id'] }}-{{ $child['id'] }}"
                                            class="flex items-center gap-2 rounded bg-surface/50 px-3 py-1.5">
                                            {{-- Child drag handle --}}
                                            <button type="button" data-drag-handle
                                                aria-label="{{ __('Drag to reorder or move') }}"
                                                class="shrink-0 cursor-grab text-text-muted hover:text-brand-primary active:cursor-grabbing">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-3.5" aria-hidden="true">
                                                    <path d="M6 4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM6 8a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM5 13a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM12 4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM11 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM12 12a1 1 0 1 1-2 0 1 1 0 0 1 2 0Z" />
                                                </svg>
                                            </button>

                                            {{-- Child reorder (fallback) --}}
                                            <div class="flex shrink-0 flex-col">
                                                <button type="button" wire:click="moveChildUp({{ $index }}, {{ $ci }})"
                                                    @if ($ci === 0) disabled @endif
                                                    aria-label="{{ __('Move up') }}"
                                                    class="text-text-muted hover:text-brand-primary disabled:opacity-30">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-3" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M11.78 9.78a.75.75 0 0 1-1.06 0L8 7.06 5.28 9.78a.75.75 0 0 1-1.06-1.06l3.25-3.25a.75.75 0 0 1 1.06 0l3.25 3.25a.75.75 0 0 1 0 1.06Z" clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                                <button type="button" wire:click="moveChildDown({{ $index }}, {{ $ci }})"
                                                    @if ($ci === count($node['children']) - 1) disabled @endif
                                                    aria-label="{{ __('Move down') }}"
                                                    class="text-text-muted hover:text-brand-primary disabled:opacity-30">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-3" aria-hidden="true">
                                                        <path fill-rule="evenodd" d="M4.22 6.22a.75.75 0 0 1 1.06 0L8 8.94l2.72-2.72a.75.75 0 1 1 1.06 1.06l-3.25 3.25a.75.75 0 0 1-1.06 0L4.22 7.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                                                    </svg>
                                                </button>
                                            </div>

                                            <span class="px-1 py-0.5 text-[10px] font-semibold uppercase tracking-wide
                                                {{ $child['type'] === 'page' ? 'bg-brand-primary/10 text-brand-primary' : 'bg-brand-secondary/10 text-brand-secondary' }}">
                                                {{ $child['type'] }}
                                            </span>

                                            <span class="flex-1 text-xs font-medium text-text">
                                                {{ $child['label_en'] }}
                                                @if ($child['label_ne'])
                                                    <span class="text-text-muted">/ {{ $child['label_ne'] }}</span>
                                                @endif
                                                @if ($child['type'] === 'link' && !empty($child['url']))
                                                    <span class="ml-1 text-text-muted">{{ $child['url'] }}</span>
                                                @endif
                                            </span>

                                            {{-- Child visible toggle --}}
                                            <button type="button" wire:click="toggleChildVisible({{ $index }}, {{ $ci }})"
                                                aria-label="{{ $child['visible'] ? __('Hide') : __('Show') }}"
                                                title="{{ $child['visible'] ? __('Hide') : __('Show') }}"
                                                class="text-text-muted hover:text-brand-primary {{ $child['visible'] ? '' : 'opacity-40' }}">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-3.5" aria-hidden="true"><path d="M8 9.5a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3Z" /><path fill-rule="evenodd" d="M1.38 8.28a.87.87 0 0 1 0-.566 7.003 7.003 0 0 1 13.238.006.87.87 0 0 1 0 .566A7.003 7.003 0 0 1 1.379 8.28ZM11 8a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" clip-rule="evenodd" /></svg>
                                            </button>

                                            {{-- Unnest (fallback) --}}
                                            <button type="button" wire:click="unnestChild({{ $index }}, {{ $ci }})"
                                                aria-label="{{ __('Remove from dropdown') }}"
                                                title="{{ __('Remove from dropdown') }}"
                                                class="text-text-muted hover:text-brand-primary">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-3.5" aria-hidden="true"><path fill-rule="evenodd" d="M3.22 7.595a.75.75 0 0 0 0 1.06l3.25 3.25a.75.75 0 0 0 1.06-1.06L5.31 8.625H12a.75.75 0 0 0 0-1.5H5.31l2.22-2.22a.75.75 0 0 0-1.06-1.06l-3.25 3.25Z" clip-rule="evenodd" /></svg>
                                            </button>

                                            {{-- Delete child --}}
                                            <button type="button" wire:click="deleteChild({{ $index }}, {{ $ci }})"
                                                wire:confirm="{{ __('Delete this child?') }}"
                                                aria-label="{{ __('common.delete') }}"
                                                class="text-text-muted hover:text-status-danger">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" fill="currentColor" class="size-3.5" aria-hidden="true"><path fill-rule="evenodd" d="M5 3.25V4H2.75a.75.75 0 0 0 0 1.5h.3l.815 8.15A1.5 1.5 0 0 0 5.357 15h5.285a1.5 1.5 0 0 0 1.493-1.35l.815-8.15h.3a.75.75 0 0 0 0-1.5H11v-.75A2.25 2.25 0 0 0 8.75 1h-1.5A2.25 2.25 0 0 0 5 3.25Zm2.25-.75a.75.75 0 0 0-.75.75V4h3v-.75a.75.75 0 0 0-.75-.75h-1.5ZM6.05 6a.75.75 0 0 1 .787.713l.275 5.5a.75.75 0 0 1-1.498.075l-.275-5.5A.75.75 0 0 1 6.05 6Zm3.9 0a.75.75 0 0 1 .712.787l-.275 5.5a.75.75 0 0 1-1.498-.075l.275-5.5a.75.75 0 0 1 .786-.711Z" clip-rule="evenodd" /></svg>
                                            </button>
                                        </div>
                                    @empty
                                        <p class="py-1 text-xs text-text-muted">{{ __('Drop a page or link here to nest it.') }}</p>
                                    @endforelse
                                </div>
                            @endif

                            {{-- Nest button — fallback for page/link nodes --}}
                            @if (in_array($node['type'], ['page', 'link']) && $dropdowns->isNotEmpty())
                                <div class="ml-10 mt-1 flex flex-wrap items-center gap-1 text-xs text-text-muted">
                                    {{ __('Nest into:') }}
                                    @foreach ($dropdowns as $dropdown)
                                        <button type="button"
                                            wire:click="nestIntoDropdown({{ $index }}, {{ array_search($dropdown, $nodes) }})"
                                            class="rounded border border-border px-1.5 py-0.5 text-[10px] font-medium text-text-muted hover:border-brand-primary hover:text-brand-primary">
                                            {{ $dropdown['label_en'] }}
                                        </button>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="px-4 py-6 text-center text-xs text-text-muted">
                            {{ __('Drag items here, or add a page, link, or dropdown above.') }}
                        </div>
                    @endforelse
                </div>
            </section>
        @endforeach
    </div>

    <div class="flex justify-end">
        <button type="button" wire:click="save"
            class="bg-brand-primary px-6 py-2 text-sm font-medium text-white transition hover:bg-brand-primary-hover focus:outline-none"
            wire:loading.attr="disabled">
            <span wire:loading.remove wire:target="save">{{ __('Save Menu') }}</span>
            <span wire:loading wire:target="save">{{ __('Saving…') }}</span>
        </button>
    </div>
</div>
