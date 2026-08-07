@props([
    'title' => null,
    'description' => null,
    'number' => null,
    'collapsible' => false,
    'collapsed' => false,
    'divider' => false,
])

@php
    $id = $collapsible ? 'section-' . Str::slug($title ?? uniqid()) : null;
    $collapseId = $collapsible ? $id : null;
@endphp

<div {{ $attributes->merge(['class' => 'space-y-4']) }}>
    @if ($divider)
        <div class="relative my-8">
            <div class="absolute inset-0 flex items-center">
                <div class="w-full border-t-2 border-border"></div>
            </div>
        </div>
    @endif

    <div class="rounded-xl border border-border bg-gradient-to-br from-surface to-white p-6 shadow-sm">
        @if ($title || $description)
            <div class="mb-6 flex items-start justify-between gap-4 border-b border-border pb-4">
                <div class="flex-1 space-y-1">
                    <div class="flex items-center gap-3">
                        @if ($number)
                            <span class="flex h-7 w-7 items-center justify-center rounded-full bg-brand-primary/10 text-sm font-bold text-brand-primary">
                                {{ $number }}
                            </span>
                        @endif
                        <h2 class="font-display text-lg font-semibold text-text">{{ $title }}</h2>
                    </div>
                    @if ($description)
                        <p class="text-sm text-text-muted">{{ $description }}</p>
                    @endif
                </div>
                @if ($collapsible)
                    <button
                        type="button"
                        @click="$refs.{{ $collapseId }}.classList.toggle('hidden')"
                        class="text-text-muted hover:text-text transition-colors"
                    >
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                @endif
            </div>
        @endif

        <div
            @if ($collapsible)
                x-ref="{{ $collapseId }}"
                @if ($collapsed) class="hidden" @endif
            @endif
        >
            {{ $slot }}
        </div>
    </div>
</div>
