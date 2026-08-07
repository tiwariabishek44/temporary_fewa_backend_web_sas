@php
    $id = 'field_' . $field->key;
    $name = 'answers[' . $field->key . ']';
    $placeholder = ($locale === 'ne' ? $field->placeholder_ne : null) ?: $field->placeholder_en;
@endphp
<div>
    @include('public.forms.partials._label', ['field' => $field, 'locale' => $locale, 'forId' => $id])
    <input type="number" id="{{ $id }}" name="{{ $name }}"
           value="{{ old('answers.' . $field->key) }}"
           @if ($field->is_required) required @endif
           placeholder="{{ $placeholder }}"
           inputmode="decimal"
           class="mt-2 block w-full rounded border border-border bg-surface px-3 py-2.5 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
    @error('answers.' . $field->key)
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
