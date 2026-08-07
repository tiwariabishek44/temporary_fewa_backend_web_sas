@props([
    'icon' => 'ph-magnifying-glass',
    'title' => 'No results found',
    'description' => null,
])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center py-12 text-center']) }}>
    <div class="flex h-16 w-16 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
        <i class="ph {{ $icon }} text-2xl"></i>
    </div>
    <h3 class="mt-4 text-sm font-semibold text-text">{{ $title }}</h3>
    @if ($description)
        <p class="mt-1 text-xs text-text-muted">{{ $description }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-4">
            {{ $slot }}
        </div>
    @endif
</div>
