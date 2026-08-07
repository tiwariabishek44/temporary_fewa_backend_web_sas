    {{-- Slim full-width brand-gradient strip — welcome text inline, compact, marquee-free --}}
    @php($welcomeTagline = \App\Support\Settings\Settings::get('org.tagline_en'))
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    <div
        data-section="welcome"
        class="relative z-10 w-full text-white shadow-md"
        style="background-image: linear-gradient(90deg, var(--color-brand-primary), var(--color-brand-secondary));"
    >
        <div class="mx-auto flex max-w-7xl flex-col items-center gap-2 px-6 py-4 text-center sm:flex-row sm:justify-center sm:gap-3 sm:text-left lg:px-8">
            <span class="font-display text-lg font-bold leading-snug sm:text-xl md:text-2xl">
                {{ __('Welcome to') }} {{ $welcomeOrgName }}
            </span>

            @if (filled($welcomeTagline))
                <span class="hidden h-5 w-px bg-white/40 sm:inline-block" aria-hidden="true"></span>
                <span class="text-sm text-white/90 sm:text-base">
                    {{ $welcomeTagline }}
                </span>
            @endif
        </div>
    </div>
