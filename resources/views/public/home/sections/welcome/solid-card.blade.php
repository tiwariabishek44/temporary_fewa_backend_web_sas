    {{-- Welcome — Solid card: solid brand card with accent underline; pulled to the top with a thin gap --}}
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    <div data-section="welcome" class="relative z-10 px-4 pt-4 pb-10 sm:pt-5 sm:pb-12 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="relative w-full max-w-3xl overflow-hidden rounded-xl px-6 py-6 text-white shadow-xl ring-1 ring-white/10 sm:px-10 sm:py-8"
                 style="background-image: linear-gradient(135deg, var(--color-brand-primary), color-mix(in srgb, var(--color-brand-primary) 78%, #000));">
                {{-- Decorative corner glow --}}
                <div class="pointer-events-none absolute -right-14 -top-14 h-44 w-44 rounded-full bg-white/10 blur-2xl" aria-hidden="true"></div>

                <div class="relative">
                    <span class="inline-block text-[0.65rem] font-semibold uppercase tracking-[0.2em] text-white/75 sm:text-xs">
                        {{ __('Welcome to') }}
                    </span>
                    <h1 class="mt-1.5 font-display text-xl font-bold leading-snug sm:text-2xl md:text-3xl">
                        {{ $welcomeOrgName }}
                    </h1>
                    <div class="mt-4 h-1 w-16 rounded-full" style="background-color: var(--color-brand-accent);" aria-hidden="true"></div>
                </div>
            </div>
        </div>
    </div>
