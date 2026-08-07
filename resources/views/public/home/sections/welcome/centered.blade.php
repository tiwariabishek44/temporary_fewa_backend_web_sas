    {{-- Welcome band — full-width, centered heading; sits below the banner (no overlap) --}}
    @php($welcomeTagline = \App\Support\Settings\Settings::get('org.tagline_en'))
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    <div data-section="welcome" class="relative z-10 bg-white py-10 sm:py-14">
        <div class="mx-auto max-w-3xl px-6 text-center">
            <h1 class="font-display text-2xl font-bold leading-tight text-text sm:text-3xl md:text-4xl">
                {{ __('Welcome to') }}
                <span class="text-brand-primary">{{ $welcomeOrgName }}</span>
            </h1>

            <div class="mx-auto mt-5 h-1 w-20 rounded-full bg-brand-primary-600"></div>

            @if (filled($welcomeTagline))
                <p class="mx-auto mt-5 max-w-2xl text-base text-text-muted sm:text-lg">
                    {{ $welcomeTagline }}
                </p>
            @endif
        </div>
    </div>
