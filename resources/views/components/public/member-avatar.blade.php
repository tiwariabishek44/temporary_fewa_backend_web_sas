@props([
    'name' => 'Member',
    'photoUrl' => null,
    'hasPhoto' => false,
    'size' => 'md',
    'ringClass' => '',
    'shape' => 'rounded',
])

@php
    $sizes = [
        'sm' => ['container' => 'h-10 w-10 text-sm', 'initials' => 'text-base'],
        'md' => ['container' => 'h-12 w-12 text-base', 'initials' => 'text-lg'],
        'lg' => ['container' => 'h-16 w-16 text-lg', 'initials' => 'text-2xl'],
    ];

    $selected = $sizes[$size] ?? $sizes['md'];

    $preparedName = trim((string) $name);
    $initials = 'LA';

    if ($preparedName !== '') {
        $parts = preg_split('/\s+/u', $preparedName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $initials = collect($parts)
            ->take(2)
            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');
    }

    $shapeMap = [
        'rounded' => 'rounded-xl',
        'square' => 'rounded-lg',
        'circle' => 'rounded-full',
    ];

    $shapeClass = $shapeMap[$shape] ?? $shape;

    $avatarClasses = array_filter([
        'relative flex shrink-0 items-center justify-center overflow-hidden border border-border bg-white text-text shadow-sm',
        $selected['container'],
        $shapeClass,
        $ringClass,
    ]);
@endphp

<div {{ $attributes->class($avatarClasses) }}>
    @if ($hasPhoto && $photoUrl)
        <img
            src="{{ $photoUrl }}"
            alt="{{ $preparedName !== '' ? $preparedName : __('members.directory.avatar_alt') }}"
            class="h-full w-full cursor-zoom-in object-cover"
            loading="lazy"
            data-lightbox-src="{{ $photoUrl }}"
            data-lightbox-alt="{{ $preparedName !== '' ? $preparedName : __('members.directory.avatar_alt') }}"
            role="button"
            tabindex="0"
            aria-label="{{ __('common.view_image') }}"
        >
    @else
        <span aria-hidden="true" class="font-semibold {{ $selected['initials'] }}">
            {{ $initials }}
        </span>
    @endif
</div>
