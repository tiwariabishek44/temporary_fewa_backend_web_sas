@php
    $id = 'field_' . $field->key;
    $multiple = (bool) ($field->settings_json['multiple'] ?? false);
    $name = 'answers[' . $field->key . ']' . ($multiple ? '[]' : '');
    $accept = $field->settings_json['accept'] ?? [];
    $acceptAttr = is_array($accept) && $accept !== []
        ? collect($accept)->map(fn ($a) => str_starts_with($a, '.') ? $a : '.' . $a)->implode(',')
        : null;
    $maxKb = $field->settings_json['max_kb'] ?? null;
@endphp
<div>
    @include('public.forms.partials._label', ['field' => $field, 'locale' => $locale, 'forId' => $id])
    <input type="file" id="{{ $id }}" name="{{ $name }}"
           @if ($multiple) multiple @endif
           @if ($field->is_required) required @endif
           @if ($acceptAttr) accept="{{ $acceptAttr }}" @endif
           data-forms-file-input
           class="mt-2 block w-full rounded border border-border bg-surface px-3 py-2 text-sm text-text file:mr-3 file:rounded file:border-0 file:bg-brand-primary file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-white">
    <div class="mt-2 hidden flex-wrap gap-2" data-forms-file-preview></div>
    @php
        $hint = [];
        if ($acceptAttr) { $hint[] = __('Allowed: :types', ['types' => $acceptAttr]); }
        if ($maxKb) { $hint[] = __('Max :size KB', ['size' => $maxKb]); }
    @endphp
    @if ($hint)
        <p class="mt-1 text-xs text-text-muted">{{ implode(' · ', $hint) }}</p>
    @endif
    @error('answers.' . $field->key)
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
    @error('answers.' . $field->key . '.*')
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
