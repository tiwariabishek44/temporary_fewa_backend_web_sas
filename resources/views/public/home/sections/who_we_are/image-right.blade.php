    {{-- Who We Are — Image on the RIGHT, text on the left. Stacks on mobile. --}}
    <section data-section="who_we_are" class="relative px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="grid items-center gap-8 lg:grid-cols-2 lg:gap-12">
                {{-- Text --}}
                <div class="order-2 space-y-5 lg:order-1 {{ empty($home['who_we_are']['image_url']) ? 'lg:col-span-2' : '' }}">
                    @if (!empty($home['who_we_are']['subtitle']))
                        <span class="inline-block text-xs font-semibold uppercase tracking-[0.2em] text-brand-primary">
                            {{ $home['who_we_are']['subtitle'] }}
                        </span>
                    @endif

                    @if (!empty($home['who_we_are']['title']))
                        <h2 class="font-display text-3xl font-bold leading-tight text-text sm:text-4xl">
                            {{ $home['who_we_are']['title'] }}
                        </h2>
                        <div class="h-1 w-16 rounded-full"
                             style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"
                             aria-hidden="true"></div>
                    @endif

                    @if (!empty($home['who_we_are']['description']))
                        <p class="text-base leading-relaxed text-text-muted lg:text-lg">
                            {{ $home['who_we_are']['description'] }}
                        </p>
                    @endif
                </div>

                {{-- Image --}}
                @if (!empty($home['who_we_are']['image_url']))
                    <div class="relative order-1 lg:order-2">
                        {{-- Decorative accent behind the image --}}
                        <div class="pointer-events-none absolute -right-4 -top-4 hidden h-24 w-24 rounded-2xl opacity-20 blur-2xl sm:block"
                             style="background: linear-gradient(135deg, var(--color-brand-secondary), var(--color-brand-primary));"
                             aria-hidden="true"></div>
                        <div class="relative overflow-hidden rounded-2xl bg-white shadow-xl ring-1 ring-border">
                            <img src="{{ $home['who_we_are']['image_url'] }}"
                                 alt="{{ $home['who_we_are']['image_alt'] ?? '' }}"
                                 class="block aspect-[4/3] w-full object-cover"
                                 loading="lazy">
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>
