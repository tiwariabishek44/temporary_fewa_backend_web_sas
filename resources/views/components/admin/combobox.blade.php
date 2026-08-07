@props([
    // REQUIRED. Alias into config('combobox.sources') — e.g. 'medicine_company'.
    // Never a model class-string (see config/combobox.php for why).
    'source',

    // Parent property this combobox writes into, e.g. 'form.company_id'.
    // Given `wire-model`, the value is two-way bound via #[Modelable] and the
    // parent needs no listener at all. This is the normal usage.
    'wireModel' => null,

    // Optional label for the event payload / DOM hook when you do NOT bind with
    // wire-model. Defaults to `wireModel`. Parents that prefer a hook listen for
    // the `combobox-selected` event: { name, value, label }.
    'name' => null,

    // Initial selection (primary key). Ignored when `wire-model` is used — the
    // bound parent property wins.
    'selected' => null,

    'placeholder' => null,

    // Show the inline "＋ Create new" affordance. Only ever effective when the
    // source is creatable in config; this can switch it off, never on.
    'creatable' => true,

    'disabled' => false,

    // Livewire key. Defaults to source+target, which is unique unless the same
    // source binds the same property twice on one page — pass one explicitly then.
    'key' => null,
])

{{--
    <x-admin.combobox> — FROZEN SIGNATURE (Medicine Catalog v2, spec §8.2).
    Wave-1/2 tracks consume this; do not change the prop names or their meaning
    without telling every track.

    Searchable, creatable select. Debounced server-side search → dropdown →
    pick → chip, plus an inline create for the missing lookup row. Server-driven
    Livewire only — no Alpine dependency.

    Usage A — bind straight into a parent property (the usual case):

        <x-admin.combobox
            source="medicine_company"
            wire-model="form.company_id"
            :placeholder="__('Search companies…')" />

    Usage B — listen for the event instead of binding:

        <x-admin.combobox
            source="medicine_generic"
            name="genericPicker"
            :selected="$genericId" />

        // in the parent component:
        #[On('combobox-selected')]
        public function onCombobox(string $name, int|string|null $value, ?string $label): void { … }

    Adding a new source (unit, business category, …): append an entry to
    config/combobox.php. No change to this component is needed.
--}}

@php
    $comboTarget = $wireModel ?? $name ?? 'default';

    $comboParams = [
        'source' => $source,
        'name' => $name ?? $wireModel ?? '',
        'selected' => $selected,
        'placeholder' => $placeholder ?? '',
        'creatable' => (bool) $creatable,
        'disabled' => (bool) $disabled,
    ];

    // Livewire reads a `wire:model` mount param and wires it to the child's
    // #[Modelable] property (Features\SupportWireModelingNestedComponents).
    if ($wireModel !== null) {
        $comboParams['wire:model'] = $wireModel;
    }
@endphp

@livewire('admin.shared.combobox', $comboParams, key($key ?? 'combobox-'.$source.'-'.$comboTarget))
