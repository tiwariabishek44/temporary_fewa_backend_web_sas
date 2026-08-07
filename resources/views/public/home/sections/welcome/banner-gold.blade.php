    {{-- Gold full-bleed welcome band — tiny tracked eyebrow over the organization name --}}
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    <div
        data-section="welcome"
        class="relative z-10 w-full text-white shadow-md"
        style="background-image: linear-gradient(90deg, color-mix(in srgb, var(--color-brand-accent) 88%, black), var(--color-brand-accent), color-mix(in srgb, var(--color-brand-accent) 88%, black));"
    >
        <div class="mx-auto flex max-w-7xl flex-col items-center gap-1 px-6 py-5 text-center sm:py-6 lg:px-8">
            <span class="text-[10px] font-semibold uppercase leading-none tracking-[0.35em] text-white/80 sm:text-xs">
                {{ __('home.welcome.eyebrow') }}
            </span>
            <h1 class="font-display text-xl font-bold leading-snug drop-shadow-sm sm:text-2xl md:text-3xl">
                {{ $welcomeOrgName }}
            </h1>
        </div>
    </div>
