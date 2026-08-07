    {{-- Hero Banner --}}
    <section data-section="banner" class="hero-gradient hero-pattern px-4 py-12 sm:px-6 sm:py-16 lg:px-8 lg:py-20">
        <div class="relative mx-auto max-w-5xl text-center">
            <div class="inline-flex items-center gap-2 rounded-full bg-white/10 px-4 py-2 backdrop-blur-sm sm:px-5 sm:py-2.5">
                <svg class="h-4 w-4 text-white" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"></path>
                </svg>
                <span class="text-xs font-bold uppercase tracking-[0.25em] text-white">{{ __('nav.public.about') }}</span>
            </div>
            <h1 class="mt-5 font-display text-4xl font-bold text-white sm:mt-6 sm:text-5xl lg:text-6xl">{{ $page['banner']['title'] }}</h1>
            @if (! empty($page['banner']['subtitle']))
                <p class="mt-3 text-base text-white/70 sm:mt-4 sm:text-lg">{{ $page['banner']['subtitle'] }}</p>
            @endif
        </div>
    </section>
