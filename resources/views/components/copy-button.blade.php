@props([
    'text' => '',
    'label' => 'Copy',
    'variant' => 'ghost',
    'showLabel' => true,
])

<button
    type="button"
    x-data="{ copied: false }"
    @click="
        navigator.clipboard.writeText(@js($text)).then(() => {
            copied = true;
            setTimeout(() => copied = false, 1200);
        }).catch(() => {});
    "
    {{ $attributes->class([
        'inline-flex items-center gap-1 rounded text-xs transition',
        'px-1.5 py-0.5 text-gray-400 hover:bg-gray-800 hover:text-gray-200' => $variant === 'ghost',
        'border border-gray-700 px-2 py-1 text-gray-200 hover:bg-gray-800' => $variant === 'outline',
        'bg-indigo-600 px-2.5 py-1 text-white hover:bg-indigo-500' => $variant === 'solid',
        // Theme-token variant for the light admin surfaces (tables, cards) where
        // the dark ghost/outline greys clash. Uses design tokens so it tracks the
        // tenant theme in both light and dark.
        'px-1.5 py-0.5 text-text-muted hover:bg-border/40 hover:text-text' => $variant === 'admin',
    ]) }}
    :title="copied ? 'Copied!' : @js($label)"
    :aria-label="copied ? 'Copied!' : @js($label)"
>
    <i class="ph ph-copy text-sm" x-show="!copied"></i>
    <i class="ph ph-check text-sm text-emerald-400" x-show="copied" x-cloak></i>
    @if ($showLabel)
        <span x-show="!copied">{{ $label }}</span>
        <span x-show="copied" x-cloak class="text-emerald-400">Copied</span>
    @endif
</button>
