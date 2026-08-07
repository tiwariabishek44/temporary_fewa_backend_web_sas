<div wire:init="loadColorsTab" class="space-y-6">
    @if (session('colors_status'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">{{ session('colors_status') }}</div>
    @endif

    @unless ($loaded)
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6 text-sm text-gray-400">
            Colors live in the tenant database. <button wire:click="loadColorsTab" class="text-brand-primary underline">Retry load</button>.
        </div>
    @else
        {{-- Base preset --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">Base Preset</h3>
            <p class="mb-4 text-xs text-gray-500">Seeds the pickers. Switching keeps your custom overrides on top.</p>
            <select wire:change="selectBasePalette($event.target.value)"
                class="rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
                @foreach ($palettes as $slug => $p)
                    <option value="{{ $slug }}" @selected($basePalette === $slug)>{{ $p['label'] }}</option>
                @endforeach
            </select>
        </div>

        {{-- Global palette --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4 flex items-center justify-between">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Global Palette</h3>
                <div class="flex gap-3">
                    <button type="button" wire:click="resetAllOverrides" class="text-xs text-gray-400 underline hover:text-gray-200">Reset all</button>
                    <button type="button" wire:click="saveOverrides" class="rounded-lg bg-brand-primary px-3 py-1.5 text-sm font-medium text-white">Save colors</button>
                </div>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($editableTokens as $token)
                    <label class="flex items-center gap-3 rounded-lg border border-gray-700 bg-gray-800/50 px-3 py-2 text-sm text-gray-300">
                        <input type="color" value="{{ $overrides[$token] ?? '#ffffff' }}"
                               wire:change="setToken('{{ $token }}', $event.target.value)"
                               class="h-7 w-7 shrink-0 cursor-pointer rounded border border-black/20 bg-transparent">
                        <span class="flex-1">{{ str_replace('_', ' ', $token) }}</span>
                        @if (isset($overrides[$token]))
                            <button type="button" wire:click="resetToken('{{ $token }}')" class="text-xs text-gray-500 hover:text-gray-300">✕</button>
                        @endif
                    </label>
                @endforeach
            </div>
            <p class="mt-3 text-xs text-gray-500">Status colors (success / warning / danger) are fixed.</p>
        </div>

        {{-- Per-section colors --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4 flex items-center justify-between">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Per-Section Colors</h3>
                <div class="flex items-center gap-3">
                    <select wire:change="switchPage($event.target.value)"
                        class="rounded-lg border border-gray-700 bg-gray-800 px-2 py-1 text-sm text-gray-200">
                        @foreach (['home', 'about'] as $pg)
                            <option value="{{ $pg }}" @selected($page === $pg)>{{ ucfirst($pg) }}</option>
                        @endforeach
                    </select>
                    <button type="button" wire:click="saveSectionColors" class="rounded-lg bg-brand-primary px-3 py-1.5 text-sm font-medium text-white">Save sections</button>
                </div>
            </div>
            <div class="space-y-2">
                @foreach ($sectionRows as $i => $row)
                    <div class="rounded-lg border border-gray-700 bg-gray-800/50 px-3 py-2">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-200">{{ $row['label'] }}</span>
                            <select wire:change="setSectionScheme({{ $i }}, $event.target.value)"
                                class="rounded-lg border border-gray-700 bg-gray-800 px-2 py-1 text-sm text-gray-200">
                                @foreach ($schemes as $scheme)
                                    <option value="{{ $scheme }}" @selected(($row['color_scheme'] ?? 'inherit') === $scheme)>{{ ucfirst($scheme) }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if (($row['color_scheme'] ?? 'inherit') === 'custom')
                            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                {{-- Intentional curated subset of ColorPalette::EDITABLE_TOKENS for per-section overrides (fewer knobs than the global picker). --}}
                                @foreach (['background', 'surface', 'text', 'text_muted', 'primary'] as $token)
                                    <label class="flex items-center gap-1 text-xs text-gray-400">
                                        <input type="color" value="{{ $row['colors'][$token] ?? '#ffffff' }}"
                                               wire:change="setSectionColor({{ $i }}, '{{ $token }}', $event.target.value)"
                                               class="h-6 w-6 cursor-pointer rounded border border-black/20 bg-transparent">
                                        {{ str_replace('_', ' ', $token) }}
                                    </label>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endunless
</div>
