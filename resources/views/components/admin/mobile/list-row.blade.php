@props([
    'href' => null,
    'title' => '',
    'subtitle' => null,
    'status' => null,        // success | warning | danger | info | muted
    'statusLabel' => null,
    'avatarUrl' => null,
    'avatarText' => null,    // overrides initials derived from title
    'avatarContain' => false, // true = show avatarUrl as a contained logo (white bg, not circle-cropped)
    'chevron' => true,
])
@php
    // Stable, lively avatar colour derived from the name (matches the mockup feel).
    $palette = ['#FB7185', '#38BDF8', '#A78BFA', '#34D399', '#FBBF24', '#F472B6', '#22D3EE', '#FB923C'];
    $key = (string) ($avatarText ?: $title);
    $bg = $palette[abs(crc32($key)) % count($palette)];

    $words = preg_split('/\s+/', trim($key)) ?: [];
    $initials = \Illuminate\Support\Str::upper(
        \Illuminate\Support\Str::substr($words[0] ?? '', 0, 1)
        . (isset($words[1]) ? \Illuminate\Support\Str::substr($words[1], 0, 1) : '')
    ) ?: '?';

    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'am-row']) }}>
    <span class="am-row__avatar {{ $avatarUrl && $avatarContain ? 'am-row__avatar--logo' : '' }}" @if (! $avatarUrl) style="background-color: {{ $bg }}" @endif>
        @if ($avatarUrl)
            <img src="{{ $avatarUrl }}" alt="" class="h-full w-full {{ $avatarContain ? 'object-contain' : 'object-cover' }}" loading="lazy">
        @else
            {{ $initials }}
        @endif
    </span>
    <span class="am-row__body">
        <span class="min-w-0 flex-1">
            <span class="am-row__title block">{{ $title }}</span>
            @if (filled($subtitle))
                <span class="am-row__sub block">{{ $subtitle }}</span>
            @endif
        </span>
        @if (trim($slot) !== '')
            {{ $slot }}
        @elseif ($status && $statusLabel)
            <span class="am-status am-status--{{ $status }}"><span class="am-status__dot"></span>{{ $statusLabel }}</span>
        @endif
        @if ($chevron)
            <i aria-hidden="true" class="ph ph-caret-right am-chev"></i>
        @endif
    </span>
</{{ $tag }}>
