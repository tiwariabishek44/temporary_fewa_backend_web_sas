@props([
    'title' => '',
    'eyebrow' => null,        // small breadcrumb/eyebrow label (e.g. "Home")
    'eyebrowHref' => null,    // link target for the eyebrow
])
{{-- Mobile page header: breadcrumb eyebrow + big title, then any tabs/segmented
     control passed as the slot. Render inside a md:hidden wrapper on each page. --}}
<div {{ $attributes->merge(['class' => 'md:hidden']) }}>
    @if (filled($eyebrow))
        @if ($eyebrowHref)
            <a href="{{ $eyebrowHref }}" class="am-eyebrow inline-flex items-center gap-0.5">
                {{ $eyebrow }}<i aria-hidden="true" class="ph ph-caret-right text-[12px] opacity-50"></i>
            </a>
        @else
            <span class="am-eyebrow">{{ $eyebrow }}</span>
        @endif
    @endif
    <h1 class="am-title {{ filled($slot->toHtml()) ? 'mb-3' : '' }}">{{ $title }}</h1>
    {{ $slot }}
</div>
