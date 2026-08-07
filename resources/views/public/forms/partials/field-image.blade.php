@php
    $id = 'field_' . $field->key;
    // Single-file image uploader. The member picks any photo; the server center
    // cover-crops it to the configured aspect ratio on submit (no cropper UI).
    $name = 'answers[' . $field->key . ']';
    $ratio = $field->settings_json['aspect_ratio'] ?? null;
    $maxKb = $field->settings_json['max_kb'] ?? null;
@endphp
<div>
    @include('public.forms.partials._label', ['field' => $field, 'locale' => $locale, 'forId' => $id])
    <input type="file" id="{{ $id }}" name="{{ $name }}"
           accept="image/*"
           @if ($field->is_required) required @endif
           data-forms-file-input
           class="mt-2 block w-full rounded border border-border bg-surface px-3 py-2 text-sm text-text file:mr-3 file:rounded file:border-0 file:bg-brand-primary file:px-3 file:py-1.5 file:text-sm file:font-medium file:text-white">
    <div class="mt-2 hidden flex-wrap gap-2" data-forms-file-preview></div>
    @php
        $hint = [];
        if ($ratio) { $hint[] = __('Auto-cropped to :ratio', ['ratio' => $ratio]); }
        if ($maxKb) { $hint[] = __('Max :size KB', ['size' => $maxKb]); }
    @endphp
    @if ($hint)
        <p class="mt-1 text-xs text-text-muted">{{ implode(' · ', $hint) }}</p>
    @endif
    @error('answers.' . $field->key)
        <p class="mt-1 text-xs text-danger">{{ $message }}</p>
    @enderror
</div>
