    {{-- Key Numbers — static grid of stat cards (no JS, dependency-free) --}}
    @if (!empty($home['who_we_are']['stats']))
        <section data-section="stats" class="bg-surface px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
            <div class="mx-auto max-w-7xl">
                <div class="grid grid-cols-2 gap-5 sm:grid-cols-3 sm:gap-6 lg:grid-cols-4">
                    @foreach ($home['who_we_are']['stats'] as $stat)
                        <div class="group relative flex flex-col items-center gap-3 overflow-hidden rounded-2xl border border-border bg-white px-6 py-8 text-center shadow-sm transition-all duration-300 hover:-translate-y-1 hover:shadow-lg">
                            <div class="absolute inset-x-0 top-0 h-1 origin-left scale-x-0 transition-transform duration-300 group-hover:scale-x-100"
                                 style="background: linear-gradient(90deg, var(--color-brand-primary), var(--color-brand-secondary));"></div>
                            <span class="font-display text-4xl font-black leading-none tracking-tight sm:text-5xl"
                                  style="background: linear-gradient(135deg, var(--color-brand-primary), var(--color-brand-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;">{{ $stat['value'] }}</span>
                            @if (!empty($stat['description']))
                                <p class="text-sm font-semibold leading-snug text-text-muted">{{ $stat['description'] }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
