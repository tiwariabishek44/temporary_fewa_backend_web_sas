    {{-- Who We Are — Refined centered text block, no image. --}}
    <section data-section="who_we_are" class="relative px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-3xl text-center">
            @if (!empty($home['who_we_are']['subtitle']))
                <span class="inline-block text-xs font-semibold uppercase tracking-[0.2em] text-brand-primary">
                    {{ $home['who_we_are']['subtitle'] }}
                </span>
            @endif

            @if (!empty($home['who_we_are']['title']))
                <h2 class="mt-4 font-display text-3xl font-bold leading-tight text-text sm:text-4xl">
                    {{ $home['who_we_are']['title'] }}
                </h2>
                <div class="mx-auto mt-5 h-1 w-20 rounded-full"
                     style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"
                     aria-hidden="true"></div>
            @endif

            @if (!empty($home['who_we_are']['description']))
                <p class="mx-auto mt-6 max-w-2xl text-base leading-relaxed text-text-muted sm:text-lg sm:leading-8">
                    {{ $home['who_we_are']['description'] }}
                </p>
            @endif
        </div>
    </section>
