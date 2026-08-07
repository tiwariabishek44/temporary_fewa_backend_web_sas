@php
    // Multi-value sibling of <x-admin.select>. The native <select multiple> stays
    // the single source of truth (carries wire:model + all attributes); Alpine hides
    // it and renders a styled button + checkbox popup that opens BELOW the control
    // and toggles native <option> selection, dispatching a native `change` so
    // wire:model picks the array up with ZERO controller changes.
    //
    // The Alpine `adminMultiselect` data factory is registered globally in
    // resources/js/bootstrap.js (NOT here) so it survives being introduced via a
    // Livewire partial update (lazy tab/modal). i18n label strings are passed in
    // via data-* attributes below since the factory lives in a static JS bundle.

    $consumerClass = $attributes->get('class', '');
    // Drop listbox sizing utilities (e.g. h-32) — they belong to the native multi-row
    // listbox, not to our single-line button wrapper.
    $wrapperClass = trim(preg_replace('/\s{2,}/', ' ', preg_replace('/\bh-\d+\b/', '', $consumerClass)));
    $nativeClass = trim('w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 '.$consumerClass);
@endphp

<div
    x-data="adminMultiselect()"
    x-id="['admin-multiselect-listbox']"
    data-placeholder="{{ __('Select options') }}"
    data-selected-suffix="{{ __('selected') }}"
    class="relative w-full {{ $wrapperClass }}"
    @keydown.escape.stop="close()"
>
    {{-- Real native multi-select — carries ALL passed attributes (wire:model, name…).
         No-JS fallback: stays visible + functional until Alpine hides it on init. --}}
    <select
        x-ref="native"
        multiple
        {{ $attributes->except('class')->merge(['class' => $nativeClass]) }}
    >
        {{ $slot }}
    </select>

    {{-- Custom UI — only shown once Alpine is running (x-cloak hides it pre-init). --}}
    <div x-cloak>
        <button
            type="button"
            @click="toggle()"
            x-effect="syncFromNative()"
            :disabled="disabled"
            :aria-expanded="open.toString()"
            aria-haspopup="listbox"
            class="flex w-full items-center justify-between gap-2 border border-border bg-surface px-3 py-1.5 text-left text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
            :class="disabled ? 'cursor-not-allowed opacity-60' : (open ? 'border-brand-primary ring-2 ring-brand-primary/40' : '')"
        >
            <span class="truncate" :class="selectedCount ? 'text-text' : 'text-text-muted'" x-text="label"></span>
            <i class="ph ph-caret-down shrink-0 text-base text-text-muted transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true"></i>
        </button>

        <div
            x-show="open"
            x-cloak
            @click.outside="close()"
            x-transition.opacity.duration.100ms
            :id="$id('admin-multiselect-listbox')"
            role="listbox"
            aria-multiselectable="true"
            class="absolute left-0 top-full z-50 mt-1 max-h-60 w-full overflow-auto border border-border bg-white shadow-lg"
        >
            <template x-if="!options.length">
                <p class="px-3 py-2 text-sm text-text-muted">&mdash;</p>
            </template>
            <template x-for="(opt, i) in options" :key="i">
                <button
                    type="button"
                    role="option"
                    :aria-selected="opt.selected.toString()"
                    @click="toggleOption(i)"
                    class="flex w-full items-center gap-2 px-3 py-1.5 text-left text-sm hover:bg-brand-primary/5 focus:bg-brand-primary/5 focus:outline-none"
                    :class="opt.selected ? 'bg-brand-primary/10 font-medium text-brand-primary' : 'text-text'"
                >
                    <span
                        class="flex h-4 w-4 shrink-0 items-center justify-center border"
                        :class="opt.selected ? 'border-brand-primary bg-brand-primary text-white' : 'border-border bg-white'"
                    >
                        <i x-show="opt.selected" class="ph ph-check text-xs" aria-hidden="true"></i>
                    </span>
                    <span class="truncate" x-text="opt.label"></span>
                </button>
            </template>
        </div>
    </div>
</div>
