@if ($enabled && $items->isNotEmpty())
<div
    class="news-ticker-strip hidden md:block w-full overflow-hidden"
    style="background-color: {{ $backgroundHex }}; color: {{ $textHex }};"
    aria-label="{{ __('ticker.aria_label', [], app()->getLocale()) ?: 'News & Notices' }}"
>
    <div class="flex min-w-0 items-stretch">
        {{-- Label badge --}}
        <div class="flex shrink-0 items-center px-3 py-2 text-xs font-bold uppercase tracking-wider" style="background-color: rgba(0,0,0,0.2);">
            {{ __('ticker.label', [], app()->getLocale()) ?: 'Latest' }}
        </div>

        {{-- Scrolling track --}}
        <div class="ticker-viewport relative min-h-[36px] min-w-0 flex-1 overflow-hidden py-2">
            <div class="ticker-track absolute inset-y-0 left-0 right-0 overflow-hidden">
                <div class="ticker-track-inner flex h-full w-max items-center whitespace-nowrap">
                    {{-- Two identical copies create the seamless translateX(-50%) loop --}}
                    @for ($copy = 0; $copy < 2; $copy++)
                        @foreach ($items as $item)
                            <a
                                href="{{ $item['url'] }}"
                                @class([
                                    'ticker-item inline-flex shrink-0 items-center gap-2 px-5 text-sm font-medium hover:opacity-80 focus:outline-none focus-visible:underline',
                                    'ticker-dup' => $copy === 1,
                                ])
                                style="color: {{ $textHex }};"
                                @if ($copy === 1) aria-hidden="true" tabindex="-1" @endif
                            >
                                <span>{{ $item['title'] }}</span>
                            </a>
                            {{-- Separator after every item keeps spacing uniform across the loop seam --}}
                            <span @class(['ticker-sep shrink-0 opacity-40', 'ticker-dup' => $copy === 1]) aria-hidden="true">&#9679;</span>
                        @endforeach
                    @endfor
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Inline (NOT @push('head')): this component renders in <body>, after the layout's
     <head> @stack('head') has already flushed — a pushed <style> is silently dropped, so
     the keyframes never load and the track sits static. Keeping the CSS inline guarantees
     the animation is defined. (Single render per page, so no duplication concern.) --}}
<style>
    .ticker-track-inner {
        /* Fallback duration if JS is unavailable; the @@push('scripts') block below
           overrides this with a constant px/sec speed measured from the content width.
           NOTE: the `@@` escape above is load-bearing — Blade compiles directives inside a
           CSS comment too, so an unescaped push directive here opens a real, never-closed
           output buffer that swallows the ticker markup. */
        animation: ticker-scroll 140s linear infinite;
        will-change: transform;
    }
    /* Pause on hover for readability */
    .news-ticker-strip:hover .ticker-track-inner {
        animation-play-state: paused;
    }

    /* --- Vertical centering: center the TEXT, not its line box. ---------------
       `h-full` + `items-center` on .ticker-track-inner already centre the item's
       *line box* perfectly: the 36px strip minus the 20px line box (Tailwind
       `text-sm` = 14px/20px) leaves exactly 8px above and 8px below. That part is
       correct — and it is why simply re-adding `items-center` never fixed this.

       The glyphs, however, are NOT centred inside that line box. The browser places
       them using the font's ascent/descent, and the font reserves ~6.5px below the
       baseline for descenders while the text's actual ink only uses ~2.5px of it.
       That leaves ~4px of dead descent reserve under the text, inside the box we so
       carefully centred — so the visible text rides high. Measured on prod
       (ncdaktm.org.np, 36px strip): `ne` ink = 8px red above / 11px below;
       Devanagari is worst because its matras overflow the font's ascent (inkAscent
       14px > fontAscent 13px) while barely using the descent.

       `text-box-trim` trims that unused ascent/descent reserve off the text box, so
       flex centring lands on the glyphs themselves. Measured after: ne 9/10, en 13/13. */
    .ticker-item > span {
        display: block;
        text-box-trim: trim-both;
        text-box-edge: cap alphabetic;
    }

    /* Firefox has no text-box-trim yet, so it keeps the untrimmed box. Cancel the same
       descent-reserve bias with a metric-derived nudge. Only Devanagari needs it —
       Latin ink already lands within ~1px of centre. */
    @supports not (text-box-trim: trim-both) {
        .ticker-item:lang(ne) > span {
            transform: translateY(1.5px);
        }
    }
    @keyframes ticker-scroll {
        from { transform: translateX(0); }
        to   { transform: translateX(-50%); }
    }
    /* Respect reduced-motion: stop auto-scroll, hide the duplicate copy, allow manual scroll. */
    @media (prefers-reduced-motion: reduce) {
        .ticker-track {
            position: static;
            overflow-x: auto;
        }
        .ticker-track-inner {
            animation: none;
            position: static;
        }
        .ticker-track-inner > .ticker-dup {
            display: none;
        }
        .news-ticker-strip .ticker-viewport {
            overflow-x: auto;
        }
    }
</style>

{{-- Keep the crawl at a constant, readable speed (px/sec) regardless of how many
     headlines are present — a fixed duration scrolls faster the more items there are.
     @push('scripts') is rendered at end of <body> (after this component), so unlike
     @push('head') it is NOT dropped. --}}
@push('scripts')
<script>
    (function () {
        var SPEED = 20; // px per second — slow, comfortable reading crawl
        function tuneTicker() {
            document.querySelectorAll('.news-ticker-strip .ticker-track-inner').forEach(function (track) {
                var oneCopyWidth = track.scrollWidth / 2; // track holds two identical copies
                if (oneCopyWidth > 0) {
                    track.style.animationDuration = Math.max(35, Math.round(oneCopyWidth / SPEED)) + 's';
                }
            });
        }
        tuneTicker();
        // Recompute once webfonts/layout settle so the measured width is accurate.
        window.addEventListener('load', tuneTicker);
    })();
</script>
@endpush
@endif
