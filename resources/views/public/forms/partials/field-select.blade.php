@php
    $id = 'field_' . $field->key;
    $name = 'answers[' . $field->key . ']';
    $current = old('answers.' . $field->key);
@endphp
<div>
    @include('public.forms.partials._label', ['field' => $field, 'locale' => $locale, 'forId' => $id])
    <select id="{{ $id }}" name="{{ $name }}"
            @if ($field->is_required) required @endif
            class="mt-2 block w-full rounded border border-border bg-surface px-3 py-2.5 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
        <option value="">{{ __('Select…') }}</option>
        @foreach ($field->options_json ?? [] as $option)
            @php($optLabel = ($locale === 'ne' ? ($option['label_ne'] ?? null) : null) ?: ($option['label_en'] ?? $option['value']))
            <option value="{{ $option['value'] }}" @selected($current === $option['value'])>{{ $optLabel }}</option>
        @endforeach
    </select>
    @error('answers.' . $field->key)
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
