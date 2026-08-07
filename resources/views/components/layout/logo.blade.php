@props([
    'name',
    'logoUrl' => null,
    'showName' => true,
])

@php
    $initials = collect(explode(' ', (string) $name))
        ->filter()
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->take(2)
        ->implode('') ?: 'FewaOMS';
@endphp

<div {{ $attributes->merge(['class' => 'flex items-center gap-3']) }}>
    @if ($logoUrl)
        <img src="{{ $logoUrl }}" alt="{{ $name }}" class="h-10 w-auto object-contain">
    @else
        <span class="inline-flex h-10 w-10 items-center justify-center rounded-full bg-brand-primary text-lg font-semibold text-white">
            {{ $initials }}
        </span>
    @endif

    @if ($showName)
        <span class="font-display text-base font-semibold text-text">{{ $name }}</span>
    @endif
</div>
