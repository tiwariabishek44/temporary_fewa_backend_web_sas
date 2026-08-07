    {{-- Who We Are Section --}}
    <section data-section="who_we_are" class="relative px-4 pt-10 pb-14 sm:px-6 sm:pb-20 md:pt-16 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="space-y-6">
                @if (!empty($home['who_we_are']['title']))
                    <h2 class="font-display text-2xl font-bold leading-tight text-text sm:text-3xl lg:text-4xl text-center">
                        {{ $home['who_we_are']['title'] }}
                    </h2>
                @endif

                @if (!empty($home['who_we_are']['description']))
                    <p class="text-base leading-relaxed text-text-muted lg:text-lg">
                        {{ $home['who_we_are']['description'] }}
                    </p>
                @endif

            </div>
        </div>
    </section>
