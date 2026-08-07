@php
    // The native <select> is the source of truth; the custom button/popup only
    // mirror it and dispatch a native `change` event so wire:model.live fires with
    // ZERO controller changes. (Per-instance ids come from Alpine's $id helper.)
    //
    // The Alpine `adminSelect` data factory is registered globally in
    // resources/js/bootstrap.js (NOT here) so it is defined before Alpine boots
    // and survives being introduced via a Livewire partial update (lazy tab/modal).

    // Pull the consumer's `class` so it lands on BOTH:
    //  - the native <select> (no-JS fallback look), and
    //  - the wrapper, so any layout-affecting utilities passed by the caller
    //    (e.g. `mt-1` for the gap under a label) still apply once the native
    //    select is hidden and the custom button takes its place.
    $consumerClass = $attributes->get('class', '');
    $nativeClass = trim('w-full border border-border bg-surface px-3 py-1.5 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40 '.$consumerClass);
@endphp

<div
    x-data="adminSelect()"
    x-id="['admin-select-listbox']"
    class="relative w-full {{ $consumerClass }}"
    @keydown.escape.stop="close()"
>
    {{-- Real native select — carries ALL passed attributes (wire:model.live, name, etc.).
         No-JS fallback: this stays visible and fully functional. Alpine hides it on init. --}}
    <select
        x-ref="native"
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
            <span class="truncate" x-text="label"></span>
            <i class="ph ph-caret-down shrink-0 text-base text-text-muted transition-transform" :class="open ? 'rotate-180' : ''" aria-hidden="true"></i>
        </button>

        <div
            x-show="open"
            x-cloak
            @click.outside="close()"
            x-transition.opacity.duration.100ms
            :id="$id('admin-select-listbox')"
            role="listbox"
            class="absolute left-0 top-full z-50 mt-1 max-h-60 w-full overflow-auto border border-border bg-white shadow-lg"
        >
            <template x-for="(opt, i) in options" :key="i">
                <button
                    type="button"
                    role="option"
                    :aria-selected="(opt.value === value).toString()"
                    @click="choose(opt.value)"
                    class="block w-full px-3 py-1.5 text-left text-sm hover:bg-brand-primary/5 focus:bg-brand-primary/5 focus:outline-none"
                    :class="opt.value === value ? 'bg-brand-primary/10 font-semibold text-brand-primary' : 'text-text'"
                    x-text="opt.label"
                ></button>
            </template>
        </div>
    </div>
</div>
