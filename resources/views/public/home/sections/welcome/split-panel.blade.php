    {{-- Welcome — Split panel: full-width diagonal brand-gradient band (ported from banner 'split') --}}
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    <div data-section="welcome"
         class="relative z-10 overflow-hidden text-white shadow-xl"
         style="background-image: linear-gradient(135deg, var(--color-brand-primary), var(--color-brand-secondary));">
        {{-- Decorative corner glow --}}
        <div class="pointer-events-none absolute -right-16 -top-16 h-48 w-48 rounded-full bg-white/10 blur-2xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-20 -left-12 h-56 w-56 rounded-full bg-black/10 blur-3xl" aria-hidden="true"></div>

        <div class="relative mx-auto max-w-7xl px-6 py-10 sm:px-10 sm:py-14 lg:px-14">
            <span class="inline-block text-xs font-semibold uppercase tracking-[0.2em] text-white/70">
                {{ __('Welcome to') }}
            </span>
            <h1 class="mt-3 font-display text-3xl font-bold leading-tight sm:text-4xl lg:text-5xl">
                {{ $welcomeOrgName }}
            </h1>
            <div class="mt-6 h-1 w-16 rounded-full bg-white/60" aria-hidden="true"></div>
        </div>
    </div>
