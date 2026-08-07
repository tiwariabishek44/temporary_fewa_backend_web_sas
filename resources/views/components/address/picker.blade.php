{{--
    The address picker — ONE partial for every country.

    It renders whatever the resolved AddressSchema hands it and knows nothing else.
    There is deliberately NO country in this file: no `@if ($country === 'NP')`, no
    province/district special case, no emirate branch. Nepal's three-tier cascade and
    the UAE's single emirate dropdown are the same three lines of Blade walking two
    different field lists — and Qatar, whose field list is EMPTY, is those same three
    lines walking nothing, which is why Qatar correctly renders a country select and
    stops. If you find yourself adding a country name here, the schema is missing
    something and THAT is what needs fixing.

    EVERY FIELD IS A <select>. There is no text branch and no number branch, because
    AddressFieldSpec can no longer express either type (owner instruction, 2026-07-14).
    A value that cannot be OFFERED cannot be TRUSTED; a field we cannot offer as a
    select does not exist.

    NO ALPINE. The public layout ships only @vite(app.js), so every tier — and the
    country search — cascades through Livewire (`wire:model.live`) and a server
    round-trip, exactly as components/registration/location-field.blade.php does. An
    Alpine-driven picker (or a JS combobox library) would work in the admin panel and
    silently die on the public registration form, which is the one place it has to work.

    Props are supplied by WithAddressCapture::addressPickerFor($kind).
--}}

@props([
    'kind',                 // 'permanent' | 'temporary'
    'fields' => [],         // list<AddressFieldSpec> — resolved + search-filtered; [] for a country with no subdivisions
    'searchable' => [],     // list<string> — field keys whose option list gets a search box
    'countries' => [],      // list<{value,label}> — already search-filtered
    'values' => [],         // current answers, keyed by field key
    'required' => false,    // does the TENANT demand this kind at all
])

<section data-address-picker="{{ $kind }}" class="space-y-4">
    <div class="space-y-1">
        <h3 class="text-sm font-semibold text-text">
            {{ __('address.kinds.'.$kind) }}
            @if ($required)
                <span class="text-status-danger" aria-hidden="true">*</span>
            @else
                <span class="ml-1 text-xs font-normal text-text-muted">({{ __('address.optional') }})</span>
            @endif
        </h3>
    </div>

    <div class="grid gap-x-4 gap-y-4 sm:grid-cols-2">
        {{-- The country is the ONE field every schema has, because it is what
             chooses the schema. Changing it resets the answers below (the trait's
             updatedAddresses hook) — a Nepali district id is meaningless in Qatar.

             It always carries a search box: ~200 options is unusable without one,
             and the box is a CONTROL, not a field — the value still comes from the
             <select> underneath it. --}}
        <div class="space-y-1 sm:col-span-2">
            <label for="address-{{ $kind }}-country" class="block text-sm font-medium text-text">
                {{ __('address.country') }}
                @if ($required)
                    <span class="text-status-danger" aria-hidden="true">*</span>
                @endif
            </label>

            <input type="search"
                   id="address-{{ $kind }}-country-search"
                   data-address-country-search="{{ $kind }}"
                   wire:model.live.debounce.300ms="addressSearch.{{ $kind }}.country_code"
                   placeholder="{{ __('address.search_country_placeholder') }}"
                   aria-controls="address-{{ $kind }}-country"
                   class="mb-1 w-full border border-border bg-surface px-3 py-1.5 text-xs text-text placeholder:text-text-muted focus:border-brand-primary focus:outline-none">

            <select id="address-{{ $kind }}-country"
                    wire:model.live="addresses.{{ $kind }}.country_code"
                    @class([
                        'w-full border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary',
                        'border-status-danger' => $errors->has('addresses.'.$kind.'.country_code'),
                        'border-border' => ! $errors->has('addresses.'.$kind.'.country_code'),
                    ])>
                <option value="">{{ __('address.select_country') }}</option>
                @foreach ($countries as $country)
                    <option value="{{ $country['value'] }}">{{ $country['label'] }}</option>
                @endforeach
            </select>

            @error('addresses.'.$kind.'.country_code')
                <p class="text-xs text-status-danger">{{ $message }}</p>
            @enderror
        </div>

        {{-- …and everything else is whatever the country said. For 195 of the 254
             countries in the dataset, that is nothing at all. --}}
        @foreach ($fields as $field)
            @php $path = 'addresses.'.$kind.'.'.$field->key; @endphp

            <div class="space-y-1">
                <label for="address-{{ $kind }}-{{ $field->key }}" class="block text-sm font-medium text-text">
                    {{ $field->label }}
                    @if ($required && $field->required)
                        <span class="text-status-danger" aria-hidden="true">*</span>
                    @endif
                </label>

                {{-- 753 local levels in one <select> is not a control, it is a
                     punishment. Same per-tier filter as WithLocationCascade, and the
                     selected option is always force-included so a chosen value can
                     never vanish from its own dropdown. --}}
                @if (in_array($field->key, $searchable, true))
                    <input type="search"
                           wire:model.live.debounce.300ms="addressSearch.{{ $kind }}.{{ $field->key }}"
                           placeholder="{{ __('address.search_placeholder') }}"
                           aria-controls="address-{{ $kind }}-{{ $field->key }}"
                           class="mb-1 w-full border border-border bg-surface px-3 py-1.5 text-xs text-text placeholder:text-text-muted focus:border-brand-primary focus:outline-none">
                @endif

                <select id="address-{{ $kind }}-{{ $field->key }}"
                        wire:model.live="{{ $path }}"
                        @class([
                            'w-full border bg-surface px-3 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary',
                            'border-status-danger' => $errors->has($path),
                            'border-border' => ! $errors->has($path),
                        ])>
                    <option value="">{{ __('address.select_option') }}</option>
                    @foreach ($field->options as $option)
                        <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                    @endforeach
                </select>

                @error($path)
                    <p class="text-xs text-status-danger">{{ $message }}</p>
                @enderror
            </div>
        @endforeach
    </div>
</section>
