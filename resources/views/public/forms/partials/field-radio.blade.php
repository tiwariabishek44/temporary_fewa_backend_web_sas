@php
    $name = 'answers[' . $field->key . ']';
    $current = old('answers.' . $field->key);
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
                <input type="radio" id="{{ $optId }}" name="{{ $name }}" value="{{ $option['value'] }}"
                       @checked($current === $option['value'])
                       @if ($field->is_required) required @endif
                       class="h-4 w-4 border-border text-brand-primary focus:ring-brand-primary">
                <span>{{ $optLabel }}</span>
            </label>
        @endforeach
    </div>
    @error('answers.' . $field->key)
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
