    {{-- Hero Banner — Full-bleed image with overlaid brand-colored welcome card --}}
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    @if (!empty($home['banner']['image_url']))
        <div data-section="banner" class="relative isolate overflow-hidden">
            {{-- Full-bleed banner image --}}
            <picture>
                @if (!empty($home['banner']['mobile_image_url']))
                    <source media="(max-width: 767px)" srcset="{{ $home['banner']['mobile_image_url'] }}">
                @endif
                <source media="(min-width: 768px)" srcset="{{ $home['banner']['image_url'] }}">
                <img src="{{ $home['banner']['image_url'] }}"
                     alt="{{ $home['banner']['image_alt'] ?? '' }}"
                     class="block w-full object-cover md:aspect-[5/2] {{ !empty($home['banner']['mobile_image_url']) ? 'aspect-[3/4]' : 'aspect-[5/2]' }}"
                     loading="eager">
            </picture>

            {{-- Gradient scrim for legibility (bottom-anchored, fades to transparent up top) --}}
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/55 via-black/15 to-transparent" aria-hidden="true"></div>

            {{-- Overlaid welcome card, bottom-left --}}
            <div class="absolute inset-x-0 bottom-0 px-4 pb-5 sm:pb-8 lg:px-8 lg:pb-12">
                <div class="mx-auto max-w-7xl">
                    <div class="inline-block max-w-[88%] rounded-xl px-5 py-4 text-white shadow-2xl ring-1 ring-white/15 backdrop-blur-sm sm:max-w-[600px] sm:px-8 sm:py-6"
                         style="background-color: color-mix(in srgb, var(--color-brand-primary) 82%, transparent);">
                        <span class="inline-block text-[0.65rem] font-semibold uppercase tracking-[0.2em] text-white/75 sm:text-xs">
                            {{ __('Welcome to') }}
                        </span>
                        <h1 class="mt-1.5 font-display text-xl font-bold leading-snug sm:text-2xl md:text-3xl">
                            {{ $welcomeOrgName }}
                        </h1>
                    </div>
                </div>
            </div>
        </div>
    @endif
