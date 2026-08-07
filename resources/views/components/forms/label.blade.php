@props([
    'for' => null,
    'required' => false,
])

<label @if ($for) for="{{ $for }}" @endif
       {{ $attributes->merge(['class' => 'block text-text-muted text-xs uppercase mb-1']) }}>
    {{ $slot }}
    @if ($required)
        <span class="text-status-danger" aria-hidden="true">*</span>
        <span class="sr-only">{{ __('common.required') }}</span>
    @endif
</label>
