    {{-- Welcome — Glass card: translucent brand card that overlaps the banner (ported from banner 'overlay-card') --}}
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    <div data-section="welcome" class="relative z-10 md:-mt-14 md:px-4 lg:px-8">
        <div class="md:mx-auto md:max-w-7xl">
            <div class="w-full rounded-xl px-6 py-5 text-white shadow-2xl ring-1 ring-white/15 backdrop-blur-sm sm:px-10 sm:py-7 md:max-w-3xl"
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
