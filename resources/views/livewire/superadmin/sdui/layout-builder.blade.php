<div class="space-y-6">

    {{-- ── Page header ────────────────────────────────────────────────── --}}
    <div class="flex items-center justify-between">
        <div>
            @if ($selectedKey)
                <div class="flex items-center gap-3">
                    <button type="button" wire:click="backToList"
                        class="text-sm text-gray-400 hover:text-white transition-colors">
                        ← All layouts
                    </button>
                    <span class="text-gray-600">/</span>
                    <h1 class="text-2xl font-bold text-white">
                        Editing: <span class="font-mono text-brand-primary">{{ $selectedKey }}</span>
                    </h1>
                </div>
            @else
                <h1 class="text-2xl font-bold text-white">SDUI Layout Builder</h1>
                <p class="mt-1 text-sm text-gray-400">Compose the bottom-nav and home widget stack for each mobile layout.</p>
            @endif
        </div>
    </div>

    {{-- ── Flash messages ─────────────────────────────────────────────── --}}
    @if (session()->has('message'))
        <div class="rounded-lg border border-green-700 bg-green-900/40 px-4 py-3 text-sm text-green-300">
            {{ session('message') }}
        </div>
    @endif

    @if (session()->has('error'))
        <div class="rounded-lg border border-red-700 bg-red-900/40 px-4 py-3 text-sm text-red-300">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-lg border border-red-700 bg-red-900/40 px-4 py-3 text-sm text-red-300 space-y-1">
            @foreach ($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach
        </div>
    @endif

    {{-- ════════════════════════════════════════════════════════════════════ --}}
    {{-- LIST MODE                                                           --}}
    {{-- ════════════════════════════════════════════════════════════════════ --}}
    @if (! $selectedKey)
        {{-- New layout. Until this existed the builder was edit-only, so creating
             a layout meant a developer writing a seeder. --}}
        <div class="mb-4 flex items-center justify-between">
            <p class="text-sm text-gray-500">Layouts are arrangements of nav + home widgets. Tenants are assigned a <em>published</em> layout.</p>

            @if (! $creating)
                <button type="button" wire:click="startCreate"
                    class="rounded bg-brand-primary px-3 py-1.5 text-xs font-medium text-white transition-opacity hover:opacity-90">
                    + New layout
                </button>
            @endif
        </div>

        @if ($creating)
            <div class="mb-4 rounded-lg border border-gray-800 bg-gray-900 p-4">
                <label class="mb-1 block text-xs uppercase tracking-wide text-gray-500" for="new-layout-name">Layout name</label>
                <div class="flex items-start gap-2">
                    <div class="flex-1">
                        <input id="new-layout-name" type="text" wire:model="newName" wire:keydown.enter="createLayout"
                            placeholder="e.g. Sports Club"
                            class="w-full rounded border border-gray-700 bg-gray-950 px-3 py-2 text-sm text-white placeholder-gray-600" />
                        @error('newName')
                            <p class="mt-1 text-xs text-red-400">{{ $message }}</p>
                        @enderror
                        <p class="mt-1 text-xs text-gray-600">
                            The key is derived from the name. It starts as a <strong>draft</strong> with a
                            minimal valid nav (home · membership · you) and cannot be assigned to a tenant until published.
                        </p>
                    </div>
                    <button type="button" wire:click="createLayout"
                        class="rounded bg-brand-primary px-3 py-2 text-xs font-medium text-white transition-opacity hover:opacity-90">Create</button>
                    <button type="button" wire:click="cancelCreate"
                        class="rounded border border-gray-700 px-3 py-2 text-xs font-medium text-gray-400 hover:text-white">Cancel</button>
                </div>
            </div>
        @endif

        @error('delete')
            <p class="mb-3 rounded border border-red-900 bg-red-950/50 px-3 py-2 text-xs text-red-300">{{ $message }}</p>
        @enderror

        <div class="overflow-hidden rounded-lg border border-gray-800 bg-gray-900">
            <table class="w-full">
                <thead class="bg-gray-950 text-left text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3 font-medium">Key</th>
                        <th class="px-4 py-3 font-medium">Name</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Version</th>
                        <th class="px-4 py-3 font-medium text-center">Nav</th>
                        <th class="px-4 py-3 font-medium text-center">Sections</th>
                        <th class="px-4 py-3 font-medium"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-800 text-sm">
                    @forelse ($layouts as $layout)
                        <tr class="hover:bg-gray-800/40">
                            <td class="px-4 py-3 font-mono text-xs text-gray-400">{{ $layout->key }}</td>
                            <td class="px-4 py-3 font-medium text-white">{{ $layout->name }}</td>
                            <td class="px-4 py-3">
                                <span @class([
                                    'rounded px-2 py-0.5 text-xs font-medium',
                                    'bg-green-900/50 text-green-300' => $layout->status === 'published',
                                    'bg-gray-700 text-gray-400' => $layout->status !== 'published',
                                ])>{{ $layout->status }}</span>
                            </td>
                            <td class="px-4 py-3 text-gray-300">v{{ $layout->version }}</td>
                            <td class="px-4 py-3 text-center text-gray-300">{{ $layout->nav_items_count }}</td>
                            <td class="px-4 py-3 text-center text-gray-300">{{ $layout->sections_count }}</td>
                            <td class="px-4 py-3 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <button type="button" wire:click="togglePublished('{{ $layout->key }}')"
                                        class="rounded border border-gray-700 px-2 py-1.5 text-xs font-medium text-gray-300 hover:text-white">
                                        {{ $layout->status === 'published' ? 'Unpublish' : 'Publish' }}
                                    </button>
                                    <button type="button" wire:click="cloneLayout('{{ $layout->key }}')"
                                        class="rounded border border-gray-700 px-2 py-1.5 text-xs font-medium text-gray-300 hover:text-white">
                                        Duplicate
                                    </button>
                                    {{-- Refused server-side when a tenant still resolves to it. --}}
                                    <button type="button" wire:click="deleteLayout('{{ $layout->key }}')"
                                        class="rounded border border-gray-700 px-2 py-1.5 text-xs font-medium text-gray-400 hover:border-red-800 hover:text-red-300">
                                        Delete
                                    </button>
                                    <button type="button"
                                        wire:click="select('{{ $layout->key }}')"
                                        class="rounded bg-brand-primary px-3 py-1.5 text-xs font-medium text-white hover:opacity-90 transition-opacity">
                                        Build / Edit
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-sm text-gray-500">
                                No layouts yet. Click <strong>+ New layout</strong> to create one.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

    {{-- ════════════════════════════════════════════════════════════════════ --}}
    {{-- EDIT MODE — three-panel builder                                     --}}
    {{-- ════════════════════════════════════════════════════════════════════ --}}
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

            {{-- ── Panel A: Bottom-nav composer ───────────────────────── --}}
            <div class="space-y-4 rounded-lg border border-gray-800 bg-gray-900 p-5">
                <div>
                    <h2 class="font-semibold text-white">Panel A — Bottom Nav</h2>
                    <p class="mt-0.5 text-xs text-gray-500">
                        home + you required · 3–5 tabs · no duplicates · home first recommended
                    </p>
                </div>

                {{-- Phone-frame nav slots --}}
                <div class="space-y-2">
                    @forelse ($nav as $i => $tabId)
                        @php $meta = $navTagsMap[$tabId] ?? null; @endphp
                        <div @class([
                            'flex items-center gap-2 rounded border px-3 py-2 text-sm transition-colors cursor-pointer',
                            'border-brand-primary bg-brand-primary/10 text-white' => $selectedSurfaceSlot === $tabId,
                            'border-gray-700 bg-gray-800 text-gray-300 hover:border-gray-600' => $selectedSurfaceSlot !== $tabId,
                        ]) wire:click="selectSlot('{{ $tabId }}')">
                            <span class="w-5 shrink-0 text-center text-xs text-gray-500">{{ $i }}</span>
                            <span class="flex-1 font-medium">{{ $meta['label'] ?? ucfirst($tabId) }}</span>
                            <span class="font-mono text-xs text-gray-500">{{ $tabId }}</span>

                            {{-- Surface-type badge --}}
                            @if ($meta && $meta['surface_type'] === 'sdui')
                                <span class="rounded bg-brand-primary/20 px-1.5 py-0.5 text-[10px] font-medium text-brand-primary uppercase tracking-wide">SDUI</span>
                            @else
                                <span class="rounded bg-gray-700 px-1.5 py-0.5 text-[10px] text-gray-400 uppercase tracking-wide">Page</span>
                            @endif

                            {{-- min_app_version --}}
                            @if ($meta)
                                <span class="text-[10px] text-gray-600">≥{{ $meta['min_app_version'] }}</span>
                            @endif

                            {{-- Move/remove controls --}}
                            <div class="flex shrink-0 items-center gap-1" wire:click.stop="">
                                <button type="button" wire:click="moveNav({{ $i }}, -1)"
                                    @if ($i === 0) disabled @endif
                                    class="rounded p-1 text-gray-500 hover:text-white disabled:opacity-30 transition-colors"
                                    title="Move up">↑</button>
                                <button type="button" wire:click="moveNav({{ $i }}, 1)"
                                    @if ($i === count($nav) - 1) disabled @endif
                                    class="rounded p-1 text-gray-500 hover:text-white disabled:opacity-30 transition-colors"
                                    title="Move down">↓</button>
                                <button type="button" wire:click="removeNav({{ $i }})"
                                    class="rounded p-1 text-red-500 hover:text-red-300 transition-colors"
                                    title="Remove">×</button>
                            </div>
                        </div>
                    @empty
                        <p class="text-center text-sm text-gray-600 py-4">No tabs yet.</p>
                    @endforelse
                </div>

                {{-- Add nav item --}}
                @if (count($availableNavTags) > 0)
                    <div class="border-t border-gray-800 pt-4">
                        <p class="mb-2 text-xs font-medium text-gray-400">Add tab</p>
                        <div class="space-y-1.5">
                            @foreach ($availableNavTags as $available)
                                <button type="button"
                                    wire:click="addNav('{{ $available['tag'] }}')"
                                    class="flex w-full items-center gap-2 rounded border border-gray-700 bg-gray-800 px-3 py-2 text-left text-sm hover:border-gray-500 hover:bg-gray-700 transition-colors">
                                    <span class="flex-1 text-gray-300">{{ $available['label'] }}</span>
                                    <span class="font-mono text-xs text-gray-600">{{ $available['tag'] }}</span>
                                    @if ($available['surface_type'] === 'sdui')
                                        <span class="rounded bg-brand-primary/20 px-1.5 py-0.5 text-[10px] font-medium text-brand-primary uppercase tracking-wide">SDUI</span>
                                    @else
                                        <span class="rounded bg-gray-700 px-1.5 py-0.5 text-[10px] text-gray-400 uppercase tracking-wide">Page</span>
                                    @endif
                                    <span class="text-[10px] text-gray-600">≥{{ $available['min_app_version'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    </div>
                @else
                    <p class="text-center text-xs text-gray-600 pt-2">All nav tabs are in use.</p>
                @endif
            </div>

            {{-- ── Panel B: Slot inspector / widget catalog ────────────── --}}
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-5 space-y-4">
                <div>
                    <h2 class="font-semibold text-white">Panel B — Slot Inspector</h2>
                    <p class="mt-0.5 text-xs text-gray-500">
                        Select a tab in Panel A to see its surface type and available widgets.
                    </p>
                </div>

                @if ($selectedSurfaceSlot && $selectedSlotMeta)
                    <div class="rounded border border-gray-700 bg-gray-800 px-4 py-3">
                        <div class="flex items-center gap-2 mb-1">
                            <span class="font-medium text-white">{{ $selectedSlotMeta['label'] }}</span>
                            <span class="font-mono text-xs text-gray-500">{{ $selectedSurfaceSlot }}</span>
                            @if ($selectedSlotMeta['surface_type'] === 'sdui')
                                <span class="rounded bg-brand-primary/20 px-1.5 py-0.5 text-[10px] font-medium text-brand-primary uppercase tracking-wide">SDUI</span>
                            @else
                                <span class="rounded bg-gray-700 px-1.5 py-0.5 text-[10px] text-gray-400 uppercase tracking-wide">Page</span>
                            @endif
                        </div>
                        <p class="text-xs text-gray-500">min_app_version ≥ {{ $selectedSlotMeta['min_app_version'] }}</p>
                    </div>

                    @if ($selectedSlotMeta['surface_type'] === 'page')
                        <div class="rounded-lg border border-gray-700 bg-gray-800/60 px-4 py-6 text-center">
                            <p class="text-sm text-gray-400">Whole page — no widget composition.</p>
                            <p class="mt-1 text-xs text-gray-600">This tab renders a native page in the mobile app.</p>
                        </div>
                    @elseif ($selectedSlotMeta['surface_type'] === 'sdui')
                        <p class="text-xs font-medium text-gray-400">Available home widgets</p>
                        <div class="space-y-2">
                            @foreach ($homeWidgets as $widget)
                                <div class="rounded border border-gray-700 bg-gray-800 px-3 py-3">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex-1 min-w-0">
                                            <p class="font-medium text-white text-sm">{{ $widget['label'] }}</p>
                                            <p class="font-mono text-[11px] text-gray-500">{{ $widget['tag'] }}</p>
                                            @if ($widget['description'])
                                                <p class="mt-1 text-xs text-gray-400 leading-snug">{{ $widget['description'] }}</p>
                                            @endif
                                            <p class="mt-1 text-[10px] text-gray-600">min_app_version ≥ {{ $widget['min_app_version'] }}</p>
                                        </div>
                                        <button type="button"
                                            wire:click="addWidget('{{ $widget['tag'] }}')"
                                            class="shrink-0 rounded bg-brand-primary px-2.5 py-1 text-xs font-medium text-white hover:opacity-90 transition-opacity">
                                            + Add
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @else
                    <div class="rounded-lg border border-dashed border-gray-700 px-4 py-8 text-center">
                        <p class="text-sm text-gray-500">Select a tab in Panel A.</p>
                    </div>
                @endif
            </div>

            {{-- ── Panel C: Home composition stack ─────────────────────── --}}
            <div class="rounded-lg border border-gray-800 bg-gray-900 p-5 space-y-4">
                <div>
                    <h2 class="font-semibold text-white">Panel C — Home Composition</h2>
                    <p class="mt-0.5 text-xs text-gray-500">Ordered widget stack rendered on the home surface (top → bottom).</p>
                </div>

                <div class="space-y-3">
                    @forelse ($sections as $i => $section)
                        @php $wMeta = $widgetMeta[$section['widget']] ?? null; @endphp
                        <div class="rounded border border-gray-700 bg-gray-800 p-3 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="w-5 shrink-0 text-center text-xs text-gray-600">{{ $i }}</span>
                                    <span class="font-medium text-white text-sm truncate">
                                        {{ $wMeta['label'] ?? $section['widget'] }}
                                    </span>
                                    <span class="font-mono text-[11px] text-gray-500 shrink-0">{{ $section['widget'] }}</span>
                                    @if ($wMeta)
                                        <span class="shrink-0 text-[10px] text-gray-600">≥{{ $wMeta['min_app_version'] }}</span>
                                    @endif
                                </div>

                                <div class="flex shrink-0 items-center gap-1">
                                    <button type="button" wire:click="moveWidget({{ $i }}, -1)"
                                        @if ($i === 0) disabled @endif
                                        class="rounded p-1 text-gray-500 hover:text-white disabled:opacity-30 transition-colors"
                                        title="Move up">↑</button>
                                    <button type="button" wire:click="moveWidget({{ $i }}, 1)"
                                        @if ($i === count($sections) - 1) disabled @endif
                                        class="rounded p-1 text-gray-500 hover:text-white disabled:opacity-30 transition-colors"
                                        title="Move down">↓</button>
                                    <button type="button" wire:click="removeWidget({{ $i }})"
                                        class="rounded p-1 text-red-500 hover:text-red-300 transition-colors"
                                        title="Remove">×</button>
                                </div>
                            </div>

                            {{-- Schema-driven config. Generated from the manifest,
                                 which is generated from the app. This used to be a
                                 raw JSON textarea an admin hand-typed. --}}
                            <div class="rounded border border-gray-800 bg-gray-900/60 p-3">
                                @include('livewire.superadmin.sdui._config-form', [
                                    'i' => $i,
                                    'schema' => $adminSchemas[$i] ?? [],
                                    'iconIds' => $iconIds,
                                    'actionTypes' => $actionTypes,
                                ])
                            </div>
                        </div>
                    @empty
                        <div class="rounded-lg border border-dashed border-gray-700 px-4 py-8 text-center">
                            <p class="text-sm text-gray-500">No widgets yet. Add one from Panel B.</p>
                        </div>
                    @endforelse
                </div>

                {{-- Save button --}}
                <div class="border-t border-gray-800 pt-4">
                    <button type="button"
                        wire:click="save"
                        wire:loading.attr="disabled"
                        class="w-full rounded bg-brand-primary px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-60 transition-opacity">
                        <span wire:loading.remove>Save layout</span>
                        <span wire:loading>Saving…</span>
                    </button>
                </div>
            </div>

        </div>{{-- /grid --}}
    @endif

</div>
