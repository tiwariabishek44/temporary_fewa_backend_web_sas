{{-- Checkbox group: multi-select. The name uses [] so PHP collects an array
     under answers[<key>], matching the FormValidationRuleBuilder array rules. --}}
@php
    $name = 'answers[' . $field->key . '][]';
    $current = (array) old('answers.' . $field->key, []);
@endphp
<div>
    @include('public.forms.partials._label', ['field' => $field, 'locale' => $locale, 'forId' => null])
    <div class="mt-2 space-y-2">
        @foreach ($field->options_json ?? [] as $i => $option)
            @php
                $optId = 'field_' . $field->key . '_' . $i;
                $optLabel = ($locale === 'ne' ? ($option['label_ne'] ?? null) : null) ?: ($option['label_en'] ?? $option['value']);
            @endphp
            <label for="{{ $optId }}" class="flex items-center gap-2.5 text-sm text-text">
                <input type="checkbox" id="{{ $optId }}" name="{{ $name }}" value="{{ $option['value'] }}"
                       @checked(in_array($option['value'], $current, true))
                       class="h-4 w-4 rounded border-border text-brand-primary focus:ring-brand-primary">
                <span>{{ $optLabel }}</span>
            </label>
        @endforeach
    </div>
    @error('answers.' . $field->key)
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
    @error('answers.' . $field->key . '.*')
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
