    {{-- Hero Banner — Split layout: brand panel + banner image side by side --}}
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    @if (!empty($home['banner']['image_url']))
        <div data-section="banner" class="bg-surface md:px-4 lg:px-8">
            <div class="md:mx-auto md:max-w-7xl">
                <div class="grid grid-cols-1 overflow-hidden md:grid-cols-2 md:rounded-2xl md:shadow-xl">
                    {{-- Brand panel --}}
                    <div class="relative flex flex-col justify-center bg-brand-primary-600 px-6 py-10 text-white sm:px-10 sm:py-14 md:order-1 md:py-16 lg:px-14"
                         style="background-image: linear-gradient(135deg, var(--color-brand-primary), var(--color-brand-secondary));">
                        {{-- Decorative corner glow --}}
                        <div class="pointer-events-none absolute -right-16 -top-16 h-48 w-48 rounded-full bg-white/10 blur-2xl" aria-hidden="true"></div>
                        <div class="pointer-events-none absolute -bottom-20 -left-12 h-56 w-56 rounded-full bg-black/10 blur-3xl" aria-hidden="true"></div>

                        <div class="relative">
                            <span class="inline-block text-xs font-semibold uppercase tracking-[0.2em] text-white/70">
                                {{ __('Welcome to') }}
                            </span>
                            <h1 class="mt-3 font-display text-3xl font-bold leading-tight sm:text-4xl lg:text-5xl">
                                {{ $welcomeOrgName }}
                            </h1>
                            <div class="mt-6 h-1 w-16 rounded-full bg-white/60" aria-hidden="true"></div>
                        </div>
                    </div>

                    {{-- Banner image --}}
                    <div class="relative md:order-2">
                        <picture>
                            @if (!empty($home['banner']['mobile_image_url']))
                                <source media="(max-width: 767px)" srcset="{{ $home['banner']['mobile_image_url'] }}">
                            @endif
                            <source media="(min-width: 768px)" srcset="{{ $home['banner']['image_url'] }}">
                            <img src="{{ $home['banner']['image_url'] }}"
                                 alt="{{ $home['banner']['image_alt'] ?? '' }}"
                                 class="block h-full w-full object-cover {{ !empty($home['banner']['mobile_image_url']) ? 'aspect-[3/4] md:aspect-auto' : 'aspect-[5/2] md:aspect-auto' }}"
                                 loading="eager">
                        </picture>
                    </div>
                </div>
            </div>
        </div>
    @endif
