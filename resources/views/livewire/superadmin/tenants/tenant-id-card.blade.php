<div wire:init="loadIdCardTab"
     x-data="{
         slotMapPresets: @js($this->slotMapPresetKeys()),
         presetNames: @js(collect($presets)->mapWithKeys(fn ($p, $k) => [$k => $p['name'] ?? $k])),
     }"
     class="space-y-6">
    @if (session('id_card_status'))
        <div class="rounded-lg border border-emerald-800 bg-emerald-900/30 px-4 py-3 text-sm text-status-success">{{ session('id_card_status') }}</div>
    @endif
    @if (session('id_card_error'))
        <div class="rounded-lg border border-red-800 bg-red-900/30 px-4 py-3 text-sm text-status-danger">{{ session('id_card_error') }}</div>
    @endif

    @unless ($loaded)
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6 text-sm text-gray-400">
            ID-card designs live in the tenant database.
            <button wire:click="loadIdCardTab" class="text-brand-primary underline">Retry load</button>.
        </div>
    @else
        {{-- ONE shared font-face <style> for every inline demo SVG on the page
             (renderPreviewSvg strips the heavy per-SVG font block), plus the tiny
             CSS that makes each demo SVG scale to its card + the x-cloak guard. --}}
        {!! $fontFaceStyle !!}
        <style>
            [data-idc-preview] svg { width: 100% !important; height: auto !important; display: block; }
            [x-cloak] { display: none !important; }
        </style>

        {{-- Current design --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-4 flex items-center justify-between">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Current ID-Card Design</h3>
                @if ($hasTemplate)
                    <span class="rounded-full bg-gray-800 px-3 py-1 text-xs text-gray-400">{{ $issuedCount }} card(s) issued</span>
                @endif
            </div>

            @if ($hasTemplate)
                <div class="flex flex-col gap-6 sm:flex-row sm:items-start">
                    {{-- Real inline demo render of the tenant's assigned design
                         (actual colours + logo/signatures + slot map). --}}
                    <div class="w-40 shrink-0 sm:w-48">
                        @if ($currentPreviewSvg)
                            <div class="overflow-hidden rounded-lg border border-black/40 bg-white shadow-lg" data-idc-preview>
                                {!! $currentPreviewSvg !!}
                            </div>
                            <p class="mt-2 text-center text-[10px] uppercase tracking-widest text-gray-600">Live demo render</p>
                        @else
                            {{-- Fallback swatch when the design cannot be previewed. --}}
                            <div class="flex h-40 w-28 flex-col overflow-hidden rounded-lg border border-black/30 shadow-lg"
                                 style="background: {{ $currentPrimary ?? '#12284C' }};">
                                <div class="flex flex-1 items-center justify-center p-2">
                                    @if ($currentLogoUrl)
                                        <img src="{{ $currentLogoUrl }}" alt="Tenant logo" class="max-h-16 max-w-full object-contain">
                                    @else
                                        <span class="text-[10px] uppercase tracking-widest text-white/70">Logo</span>
                                    @endif
                                </div>
                                <div class="h-6" style="background: {{ $currentSecondary ?? '#C9A24B' }};"></div>
                                <div class="h-2" style="background: {{ $currentAccent ?? '#C9A24B' }};"></div>
                            </div>
                        @endif
                    </div>

                    <div class="flex-1 space-y-3 text-sm">
                        <div>
                            <span class="text-gray-500">Design name:</span>
                            <span class="ml-2 font-medium text-gray-200">{{ $currentName }}</span>
                        </div>
                        <div>
                            <span class="text-gray-500">Preset / layout:</span>
                            <span class="ml-2 font-mono text-xs text-gray-300">{{ $currentPresetKey }} / {{ $currentLayoutKey }}</span>
                        </div>
                        <div class="flex flex-wrap gap-4 pt-1">
                            @foreach (['Primary' => $currentPrimary, 'Secondary' => $currentSecondary, 'Accent' => $currentAccent] as $label => $hex)
                                <div class="flex items-center gap-2">
                                    <span class="inline-block h-5 w-5 rounded border border-black/30" style="background: {{ $hex ?? 'transparent' }};"></span>
                                    <span class="text-xs text-gray-400">{{ $label }} <span class="font-mono">{{ $hex ?? '—' }}</span></span>
                                </div>
                            @endforeach
                        </div>

                        @if ($currentPresidentSignatureUrl || $currentSecretarySignatureUrl)
                            <div class="flex flex-wrap gap-6 pt-1">
                                @foreach (['President' => $currentPresidentSignatureUrl, 'Secretary' => $currentSecretarySignatureUrl] as $label => $sigUrl)
                                    <div>
                                        <span class="text-xs text-gray-500">{{ $label }} signature</span>
                                        <div class="mt-1 flex h-10 w-32 items-center justify-center rounded border border-gray-700 bg-white/5">
                                            @if ($sigUrl)
                                                <img src="{{ $sigUrl }}" alt="{{ $label }} signature" class="max-h-9 max-w-full object-contain">
                                            @else
                                                <span class="text-[10px] text-gray-600">— none —</span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                        @if ($currentPresidentName !== '')
                            <p class="pt-1 text-xs text-gray-500">
                                President name ("प्रमाणित गर्ने"): <span class="font-medium text-gray-300">{{ $currentPresidentName }}</span>
                            </p>
                        @endif

                        @if (! empty($currentFields))
                            <div class="pt-2">
                                <span class="text-xs text-gray-500">Field slot map ({{ count($currentFields) }} token{{ count($currentFields) === 1 ? '' : 's' }}):</span>
                                <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                                    @foreach ($currentFields as $slot)
                                        @if (is_array($slot) && isset($slot['token']))
                                            <span class="font-mono text-[11px] text-gray-400">
                                                {{ $slot['token'] }}<span class="text-gray-600"> ← {{ $slot['source'] ?? '—' }}</span>
                                            </span>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @else
                <div class="rounded-lg border border-dashed border-gray-700 bg-gray-800/40 p-6 text-center">
                    <p class="mb-3 text-sm text-gray-400">This tenant has no ID-card design yet. New members will not receive a card until one exists.</p>
                    <button type="button" wire:click="seedDefault" wire:loading.attr="disabled"
                        class="rounded-lg bg-brand-primary px-4 py-2 text-sm font-medium text-white disabled:opacity-50">
                        Seed default design
                    </button>
                    <p class="mt-2 text-xs text-gray-500">Creates one <span class="font-mono">vertical-standard</span> default, auto-filled from the tenant theme colours and org name.</p>
                </div>
            @endif
        </div>

        {{-- Design gallery: every available design, each with a LIVE demo render.
             Selecting a card sets $presetKey (deferred wire:model — no round-trip);
             the reassign form below then applies it. --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <div class="mb-1 flex items-center justify-between">
                <h3 class="text-sm font-semibold uppercase tracking-wide text-gray-400">Choose an ID-Card Design</h3>
                <span class="text-xs text-gray-500">{{ count($galleryPreviews) }} design{{ count($galleryPreviews) === 1 ? '' : 's' }} available</span>
            </div>
            <p class="mb-5 text-xs text-gray-500">
                Every design is shown with a live demo render using this tenant's branding (logo, colours, signatures) and
                sample member data. Pick one, then adjust the branding below and save.
                <span class="text-gray-600">Designs marked <span class="rounded bg-gray-800 px-1 py-0.5 text-[9px] uppercase tracking-wide text-gray-400">Legacy</span>
                are older layouts kept for compatibility — still selectable.</span>
            </p>

            @if (empty($galleryPreviews))
                <p class="rounded-lg border border-dashed border-gray-700 bg-gray-800/40 p-4 text-center text-xs text-gray-500">
                    Demo previews could not be built for this tenant. You can still assign a design using the form below.
                </p>
            @else
                <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                    @foreach ($galleryPreviews as $p)
                        <label class="group relative block cursor-pointer rounded-lg border p-2 transition"
                               :class="$wire.presetKey === @js($p['key'])
                                   ? 'border-brand-primary ring-2 ring-brand-primary/60 bg-brand-primary/5'
                                   : 'border-gray-800 bg-gray-950/40 hover:border-gray-600'">
                            <input type="radio" wire:model="presetKey" value="{{ $p['key'] }}"
                                   @checked($presetKey === $p['key']) class="sr-only">

                            <div class="overflow-hidden rounded-md border border-black/40 bg-white shadow-sm" data-idc-preview>
                                @if ($p['svg'])
                                    {!! $p['svg'] !!}
                                @else
                                    <div class="flex aspect-[2/3] items-center justify-center p-3 text-center text-[10px] text-gray-500">
                                        {{ $p['error'] ?? 'Preview unavailable' }}
                                    </div>
                                @endif
                            </div>

                            <div class="mt-2 flex items-start justify-between gap-1">
                                <span class="text-xs font-medium leading-tight text-gray-200">{{ $p['name'] }}</span>
                                @unless ($p['selectable'])
                                    <span class="shrink-0 rounded bg-gray-800 px-1.5 py-0.5 text-[9px] uppercase tracking-wide text-gray-400">Legacy</span>
                                @endunless
                            </div>
                            <div class="font-mono text-[10px] text-gray-600">{{ $p['layout_key'] }}</div>

                            <span x-show="$wire.presetKey === @js($p['key'])" x-cloak
                                  class="absolute right-3 top-3 flex h-6 w-6 items-center justify-center rounded-full bg-brand-primary text-xs font-bold text-white shadow">✓</span>
                        </label>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Reassign / update branding --}}
        <div class="rounded-lg border border-gray-800 bg-gray-900 p-6">
            <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-gray-400">
                {{ $hasTemplate ? 'Reassign / Update Branding' : 'Assign a Design' }}
            </h3>

            {{-- D3 warning: future members only, existing cards unchanged. --}}
            <div class="mb-5 rounded-lg border border-amber-800/60 bg-amber-900/20 px-4 py-3 text-xs text-amber-200/90">
                <strong class="font-semibold">Applies to new members only.</strong>
                Saving mints a new immutable design version and makes it the default. Cards that have
                <em>already</em> been issued keep their current design and are <strong>not</strong> regenerated.
            </div>

            <form wire:submit.prevent="assignDesign" class="space-y-4">
                {{-- The gallery above IS the preset picker (sets $presetKey). --}}
                <div class="rounded-lg border border-gray-800 bg-gray-950/40 px-3 py-2 text-xs text-gray-400">
                    Selected design:
                    <span class="ml-1 font-medium text-gray-200" x-text="presetNames[$wire.presetKey] ?? $wire.presetKey"></span>
                    <span class="ml-1 font-mono text-gray-600" x-text="'(' + $wire.presetKey + ')'"></span>
                    — pick a different one from the gallery above.
                    @error('presetKey') <span class="ml-2 text-status-danger">{{ $message }}</span> @enderror
                </div>

                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-400">Design name</label>
                    <input type="text" wire:model="name"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200 sm:w-96">
                    @error('name') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3 sm:max-w-xl">
                    @foreach (['primaryColor' => 'Primary', 'secondaryColor' => 'Secondary', 'accentColor' => 'Accent'] as $prop => $label)
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-400">{{ $label }} colour</label>
                            <div class="flex items-center gap-2">
                                <input type="color" wire:model="{{ $prop }}"
                                    value="{{ ${$prop} ?: '#000000' }}"
                                    class="h-9 w-9 shrink-0 cursor-pointer rounded border border-black/20 bg-transparent">
                                <input type="text" wire:model="{{ $prop }}" placeholder="#RRGGBB"
                                    class="w-full rounded-lg border border-gray-700 bg-gray-800 px-2 py-1.5 font-mono text-xs text-gray-200">
                            </div>
                            @error($prop) <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500">Tip: colours only re-tint the design — the layout is chosen from the gallery. Save to apply your changes, then the current design above re-renders.</p>

                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-400">Logo (optional — replaces the current logo on the new version)</label>
                    <input type="file" wire:model="logoUpload" accept="image/png,image/jpeg,image/webp"
                        class="block w-full text-xs text-gray-400 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-800 file:px-3 file:py-2 file:text-sm file:text-gray-200">
                    <div wire:loading wire:target="logoUpload" class="mt-1 text-xs text-gray-500">Uploading…</div>
                    @error('logoUpload') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                </div>

                {{-- Attestation signatures — carried forward unless replaced. --}}
                <div class="grid grid-cols-1 gap-4 sm:max-w-xl sm:grid-cols-2">
                    @foreach (['presidentSignatureUpload' => 'President signature', 'secretarySignatureUpload' => 'Secretary signature'] as $prop => $label)
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-400">{{ $label }} (optional)</label>
                            <input type="file" wire:model="{{ $prop }}" accept="image/png,image/jpeg,image/webp"
                                class="block w-full text-xs text-gray-400 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-800 file:px-3 file:py-2 file:text-sm file:text-gray-200">
                            <div wire:loading wire:target="{{ $prop }}" class="mt-1 text-xs text-gray-500">Uploading…</div>
                            @error($prop) <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                </div>
                <p class="text-xs text-gray-500">Transparent PNG signatures render best. Both are required on the card for the attestation block to appear.</p>

                <div class="sm:max-w-xl">
                    <label class="mb-1 block text-xs font-medium text-gray-400">President / approver name</label>
                    <input type="text" wire:model="presidentName" placeholder="e.g. राम बहादुर थापा"
                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 text-sm text-gray-200">
                    @error('presidentName') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                    <p class="mt-1 text-xs text-gray-500">
                        Printed under the "प्रमाणित गर्ने" (Certified by) label next to the president's signature above
                        (institutional-portrait / institutional-portrait-v2 designs). Leave blank to keep the name blank on the card.
                    </p>
                </div>

                {{-- Card fields picker — shown (client-side) only for slot-map designs.
                     PRIMARY UI for institutional-portrait-v2's per-tenant fields: name /
                     issue date / end date are always on and cannot be removed (no control
                     for them exists — they render from the Renderer's own fixed tokens
                     regardless of this picker); up to 6 more fields fill the card's
                     remaining rows, chosen from this tenant's own available fields
                     (built-in member columns + this tenant's own registration fields,
                     including permanent / temporary address when collected). --}}
                <div x-show="slotMapPresets.includes($wire.presetKey)" x-cloak class="space-y-4">
                    <div class="rounded-lg border border-gray-800 bg-gray-950/40 p-4">
                        <h4 class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-400">Card fields</h4>
                        <p class="mb-3 text-xs text-gray-500">
                            <span class="font-medium text-gray-300">Name</span>, <span class="font-medium text-gray-300">issue date</span> and
                            <span class="font-medium text-gray-300">end date</span> always appear on the card and cannot be removed.
                            Pick up to 6 more fields below to fill the card's remaining rows — including this tenant's own
                            registration fields (e.g. permanent / temporary address). Leave a slot on
                            <span class="font-mono">— none —</span> to leave that row blank.
                        </p>

                        <div class="mb-4 flex flex-wrap gap-2">
                            <span class="rounded-full bg-gray-800 px-3 py-1 text-xs text-gray-300">✓ Name</span>
                            <span class="rounded-full bg-gray-800 px-3 py-1 text-xs text-gray-300">✓ Issue date</span>
                            <span class="rounded-full bg-gray-800 px-3 py-1 text-xs text-gray-300">✓ End date</span>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            @foreach (range(1, 6) as $slot)
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-400">Field {{ $slot }}</label>
                                    <select wire:model.live="rowFieldChoices.{{ $slot }}"
                                        class="w-full rounded-lg border border-gray-700 bg-gray-800 px-2 py-1.5 text-xs text-gray-200">
                                        <option value="">— none —</option>
                                        @php
                                            $standardOpts = collect($rowFieldCatalog)->where('group', 'standard');
                                            $customOpts = collect($rowFieldCatalog)->where('group', 'custom');
                                            $existingOpts = collect($rowFieldCatalog)->where('group', 'existing');
                                        @endphp
                                        @if ($standardOpts->isNotEmpty())
                                            <optgroup label="Standard fields">
                                                @foreach ($standardOpts as $entry)
                                                    <option value="{{ $entry['source'] }}">{{ $entry['label_en'] }} ({{ $entry['label_ne'] }})</option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                        @if ($customOpts->isNotEmpty())
                                            <optgroup label="This tenant's registration fields">
                                                @foreach ($customOpts as $entry)
                                                    <option value="{{ $entry['source'] }}">{{ $entry['label_en'] }} ({{ $entry['label_ne'] }})</option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                        @if ($existingOpts->isNotEmpty())
                                            <optgroup label="Currently configured (not in the standard list)">
                                                @foreach ($existingOpts as $entry)
                                                    <option value="{{ $entry['source'] }}">{{ $entry['label_ne'] }} — {{ $entry['source'] }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endif
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div x-data="{ showAdvanced: false }">
                        <button type="button" @click="showAdvanced = !showAdvanced" class="text-xs text-brand-primary underline">
                            <span x-show="!showAdvanced">Show advanced (raw JSON)</span>
                            <span x-show="showAdvanced" x-cloak>Hide advanced (raw JSON)</span>
                        </button>
                        <div x-show="showAdvanced" x-cloak class="mt-2">
                            <label class="mb-1 block text-xs font-medium text-gray-400">Field slot map (advanced) — JSON</label>
                            <p class="mb-2 text-xs text-gray-500">
                                The picker above manages the 6 configurable rows reflected here. Use this raw view only for
                                what the picker doesn't model — the <span class="font-mono">text:</span> branding literals
                                (estd year, registration numbers) or an exotic hand-edited binding.
                                <span class="font-mono">custom:&lt;code&gt;</span> reads a registration field;
                                <span class="font-mono">column:&lt;path&gt;</span> a member column/relation; append
                                <span class="font-mono">|bs</span> to render a date in Bikram Sambat.
                            </p>
                            <textarea wire:model="fieldsJson" rows="12"
                                class="w-full rounded-lg border border-gray-700 bg-gray-800 px-3 py-2 font-mono text-xs text-gray-200"></textarea>
                            @error('fieldsJson') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>
                </div>

                <div class="pt-2">
                    <button type="submit" wire:loading.attr="disabled"
                        wire:target="assignDesign,logoUpload,presidentSignatureUpload,secretarySignatureUpload"
                        class="rounded-lg bg-brand-primary px-4 py-2 text-sm font-medium text-white disabled:opacity-50">
                        {{ $hasTemplate ? 'Save new version' : 'Assign design' }}
                    </button>
                </div>
            </form>
        </div>
    @endunless
</div>
