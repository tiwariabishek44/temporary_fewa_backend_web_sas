@props(['name', 'value' => '', 'label' => '', 'error' => null])

<div
    x-data="{ body: @js($value) }"
    x-init="$watch('body', v => $wire.set(@js($name), v))"
>
    @if($label)
        <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted mb-1">{{ $label }}</label>
    @endif
    <textarea
        x-model="body"
        rows="12"
        class="mt-1 w-full border border-border px-3 py-2 text-sm font-mono leading-relaxed"
        placeholder="HTML content…"
    ></textarea>
    @if($error)
        <span class="block text-xs text-status-danger mt-1">{{ $error }}</span>
    @endif
</div>
