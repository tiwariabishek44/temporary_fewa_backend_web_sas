{{-- Clamped president message body + vanilla-JS "Read more" toggle.
     Public pages have no Alpine, so app.js#initPresidentReadMore drives this.
     The toggle is hidden by default and only revealed by JS when the text
     actually overflows the 14-line clamp. --}}
<div class="flex-1" data-president-readmore>
    <p data-president-body
       class="overflow-hidden text-base leading-relaxed text-text-muted sm:text-lg sm:leading-8"
       style="display: -webkit-box; -webkit-line-clamp: 14; -webkit-box-orient: vertical;">
        {{ $body }}
    </p>
    <button type="button"
            data-president-toggle
            aria-expanded="false"
            data-more="{{ __('home.actions.read_more') }}"
            data-less="{{ __('home.actions.read_less') }}"
            class="mt-3 hidden items-center gap-1 text-sm font-semibold text-brand-primary transition hover:underline focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
        <span data-president-toggle-label>{{ __('home.actions.read_more') }}</span>
        <svg data-president-toggle-icon class="h-4 w-4 transition-transform" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
            <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.06l3.71-3.83a.75.75 0 111.08 1.04l-4.25 4.39a.75.75 0 01-1.08 0L5.21 8.27a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
        </svg>
    </button>
</div>
