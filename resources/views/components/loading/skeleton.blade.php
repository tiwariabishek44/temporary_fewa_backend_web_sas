@props([
    'type' => 'text', // text, title, avatar, card, image
    'lines' => 3,
    'width' => 'full',
])

@php
    $widthClasses = [
        'full' => 'w-full',
        '3/4' => 'w-3/4',
        '1/2' => 'w-1/2',
        '1/3' => 'w-1/3',
        '1/4' => 'w-1/4',
    ];

    $widthClass = $widthClasses[$width] ?? $widthClasses['full'];
@endphp

<div {{ $attributes->merge(['class' => 'animate-pulse']) }}>
    @if ($type === 'text')
        <div class="space-y-3">
            @for ($i = 0; $i < $lines; $i++)
                <div class="h-4 bg-gray-200 rounded {{ $i === $lines - 1 ? 'w-2/3' : $widthClass }}"></div>
            @endfor
        </div>
    @elseif ($type === 'title')
        <div class="h-8 bg-gray-200 rounded {{ $widthClass }} mb-4"></div>
    @elseif ($type === 'avatar')
        <div class="w-12 h-12 bg-gray-200 rounded-full"></div>
    @elseif ($type === 'image')
        <div class="aspect-video bg-gray-200 rounded-lg {{ $widthClass }}"></div>
    @elseif ($type === 'card')
        <div class="border border-border rounded-lg p-6 space-y-4">
            <div class="h-6 bg-gray-200 rounded w-3/4"></div>
            <div class="space-y-3">
                <div class="h-4 bg-gray-200 rounded w-full"></div>
                <div class="h-4 bg-gray-200 rounded w-5/6"></div>
                <div class="h-4 bg-gray-200 rounded w-2/3"></div>
            </div>
            <div class="flex gap-2 pt-4">
                <div class="h-10 bg-gray-200 rounded w-24"></div>
                <div class="h-10 bg-gray-200 rounded w-24"></div>
            </div>
        </div>
    @elseif ($type === 'list-item')
        <div class="flex items-center gap-4 p-4 border-b border-border">
            <div class="w-12 h-12 bg-gray-200 rounded-full flex-shrink-0"></div>
            <div class="flex-1 space-y-2">
                <div class="h-4 bg-gray-200 rounded w-1/3"></div>
                <div class="h-3 bg-gray-200 rounded w-1/2"></div>
            </div>
        </div>
    @elseif ($type === 'table-row')
        <tr>
            <td class="px-6 py-4"><div class="h-4 bg-gray-200 rounded w-full"></div></td>
            <td class="px-6 py-4"><div class="h-4 bg-gray-200 rounded w-3/4"></div></td>
            <td class="px-6 py-4"><div class="h-4 bg-gray-200 rounded w-1/2"></div></td>
        </tr>
    @else
        {{ $slot }}
    @endif
</div>
