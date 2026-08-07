@props([
    'size' => 'md', // sm, md, lg
    'color' => 'primary',
    'text' => null,
])

@php
    $sizeClasses = [
        'sm' => 'w-5 h-5 border-2',
        'md' => 'w-10 h-10 border-3',
        'lg' => 'w-16 h-16 border-4',
    ];

    $colorClasses = [
        'primary' => 'border-brand-primary',
        'white' => 'border-white',
        'secondary' => 'border-brand-secondary',
        'accent' => 'border-brand-accent',
    ];

    $spinnerClass = $sizeClasses[$size] ?? $sizeClasses['md'];
    $borderColor = $colorClasses[$color] ?? $colorClasses['primary'];
@endphp

<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center gap-3']) }}>
    <div class="relative">
        <div class="spinner {{ $spinnerClass }} border-gray-200 rounded-full"></div>
        <div
            class="spinner {{ $spinnerClass }} rounded-full absolute top-0 left-0 {{ $borderColor }} border-t-transparent animate-spin">
        </div>
    </div>

    @if ($text)
        <p class="text-sm text-text-muted animate-pulse">{{ $text }}</p>
    @endif
</div>
