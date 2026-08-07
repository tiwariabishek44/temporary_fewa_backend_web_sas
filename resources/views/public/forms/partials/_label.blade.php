{{-- Shared field label + optional help text. Expects $field, $locale, $forId. --}}
@php
    $labelText = ($locale === 'ne' ? $field->label_ne : null) ?: $field->label_en;
    $helpText = ($locale === 'ne' ? $field->help_ne : null) ?: $field->help_en;
@endphp
<label @if (!empty($forId)) for="{{ $forId }}" @endif class="block text-sm font-semibold text-text">
    {{ $labelText }}
    @if ($field->is_required)
        <span class="text-danger">*</span>
    @endif
</label>
@if (filled($helpText))
    <p class="mt-1 text-xs text-text-muted">{{ $helpText }}</p>
@endif
