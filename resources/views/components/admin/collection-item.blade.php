@props([
    'title' => '',
    'index' => null,
    'canRemove' => true,
    'removeAction' => null,
    'collapsible' => true,
    'collapsed' => false,
])

@php
    $itemId = 'item-' . ($index ?? uniqid());
@endphp

<div
    x-data="{ expanded: {{ $collapsed ? 'false' : 'true' }} }"
    {{ $attributes->merge(['class' => 'rounded-xl border-2 border-border bg-white shadow-sm transition-all hover:border-brand-primary/30']) }}
>
    <!-- Header -->
    <div class="flex items-center justify-between gap-4 px-5 py-4">
        <div class="flex items-center gap-3">
            @if ($collapsible)
                <button
                    type="button"
                    @click="expanded = !expanded"
                    class="text-text-muted hover:text-text transition-colors"
                >
                    <svg
                        class="h-5 w-5 transition-transform"
                        :class="{ 'rotate-180': expanded }"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>
            @endif

            <h3 class="text-sm font-semibold uppercase tracking-wide text-text">
                {{ $title }}
            </h3>
        </div>

        @if ($canRemove && $removeAction)
            <button
                type="button"
                wire:click="{{ $removeAction }}"
                class="rounded-lg px-3 py-1.5 text-xs font-semibold text-danger hover:bg-danger/10 transition-colors"
            >
                <svg class="inline-block h-4 w-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                </svg>
                Remove
            </button>
        @endif
    </div>

    <!-- Content -->
    <div
        x-show="expanded"
        x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0 transform -translate-y-2"
        x-transition:enter-end="opacity-100 transform translate-y-0"
        x-transition:leave="transition ease-in duration-150"
        x-transition:leave-start="opacity-100 transform translate-y-0"
        x-transition:leave-end="opacity-0 transform -translate-y-2"
        class="border-t border-border px-5 py-5 space-y-4"
    >
        {{ $slot }}
    </div>
</div>
