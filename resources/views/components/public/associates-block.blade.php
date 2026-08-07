@props([
    'placement',
    // 'band'   → full-width section (above-footer default)
    // 'footer' → compact, on-footer logo row (white chips)
    'variant' => 'band',
    // Optional pre-fetched collection. When provided, the block skips its own
    // query (lets a caller — e.g. the footer — gate + render with one query).
    'items' => null,
])

@php
    use App\Support\Content\HomePageRepository;

    $associates = $items !== null
        ? $items
        : HomePageRepository::associatesForPlacement($placement, app()->getLocale());
@endphp

{{-- Empty placement renders nothing at all (no wrapper, no heading). --}}
@if (! empty($associates))
    @if ($variant === 'footer')
        {{-- Compact logo row for the footer: each logo sits on a small rounded
             white chip so brand colours and white-on-transparent logos both show
             against the dark footer background. --}}
        <div class="hidden flex-wrap items-center justify-center gap-3 sm:justify-start lg:flex">
            @foreach ($associates as $associate)
                @php
                    $alt = $associate['logo_alt'] ?? $associate['name'] ?? __('associates.logo_fallback_alt');
                    $logoMarkup = '<img src="'.e($associate['logo_url']).'" alt="'.e($alt).'" loading="lazy" '
                        .'class="h-8 w-auto max-w-[110px] object-contain" />';
                    $chipClasses = 'inline-flex items-center justify-center rounded-md bg-white px-3 py-2 shadow-sm ring-1 ring-black/5';
                @endphp

                @if (! empty($associate['link_url']))
                    <a href="{{ $associate['link_url'] }}" target="_blank" rel="noopener noreferrer"
                       @if (! empty($associate['name'])) title="{{ $associate['name'] }}" @endif
                       class="{{ $chipClasses }} transition duration-300 hover:shadow-md">
                        {!! $logoMarkup !!}
                    </a>
                @else
                    <span class="{{ $chipClasses }}" @if (! empty($associate['name'])) title="{{ $associate['name'] }}" @endif>
                        {!! $logoMarkup !!}
                    </span>
                @endif
            @endforeach
        </div>
    @else
        {{-- Full-width band: grayscale logos that bloom to full colour on hover. --}}
        <section data-associates-block="{{ $placement }}" class="hidden border-t border-border bg-surface lg:block">
            <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-12 lg:px-8">
                <div class="flex flex-wrap items-center justify-center gap-x-10 gap-y-8 sm:gap-x-14">
                    @foreach ($associates as $associate)
                        @php
                            $alt = $associate['logo_alt'] ?? $associate['name'] ?? __('associates.logo_fallback_alt');
                            $logoMarkup = '<img src="'.e($associate['logo_url']).'" alt="'.e($alt).'" loading="lazy" '
                                .'class="h-12 w-auto max-w-[160px] object-contain grayscale opacity-60 transition duration-300 ease-out group-hover:grayscale-0 group-hover:opacity-100 sm:h-14" />';
                        @endphp

                        @if (! empty($associate['link_url']))
                            <a href="{{ $associate['link_url'] }}" target="_blank" rel="noopener noreferrer"
                               @if (! empty($associate['name'])) title="{{ $associate['name'] }}" @endif
                               class="group flex items-center justify-center">
                                {!! $logoMarkup !!}
                            </a>
                        @else
                            <span class="group flex items-center justify-center" @if (! empty($associate['name'])) title="{{ $associate['name'] }}" @endif>
                                {!! $logoMarkup !!}
                            </span>
                        @endif
                    @endforeach
                </div>
            </div>
        </section>
    @endif
@endif
