    {{-- President Message — variant: quote (editorial pull-quote) --}}
    <section data-section="president" class="relative bg-surface px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl">
            {{-- Fixed Title (centered for editorial treatment) --}}
            <div class="mb-12 flex flex-col items-center text-center">
                <h2 class="font-display text-3xl font-bold leading-tight text-text sm:text-4xl">
                    {{ __('Message From The President') }}
                </h2>
                <div class="mt-3 h-1.5 w-24 rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
            </div>

            <figure class="relative mx-auto max-w-4xl overflow-hidden rounded-2xl border border-border bg-white px-6 py-12 shadow-lg sm:px-12 sm:py-16">
                {{-- Decorative gradient accent strip --}}
                <div class="absolute inset-x-0 top-0 h-1.5" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>

                {{-- Large stylized opening quotation mark --}}
                <span aria-hidden="true"
                      class="pointer-events-none absolute left-4 top-2 select-none font-display text-[7rem] leading-none text-brand-primary opacity-10 sm:left-8 sm:top-4 sm:text-[10rem]">
                    &ldquo;
                </span>

                <div class="relative">
                    @if (!empty($home['president']['subtitle']))
                        <p class="mb-6 text-center text-sm font-semibold uppercase tracking-wider text-brand-primary">
                            {{ $home['president']['subtitle'] }}
                        </p>
                    @endif

                    @if (!empty($home['president']['body']))
                        <blockquote class="mx-auto max-w-3xl text-center text-lg font-medium leading-relaxed text-text sm:text-xl sm:leading-9">
                            {{ $home['president']['body'] }}
                        </blockquote>
                    @endif

                    {{-- Avatar + name + position beneath --}}
                    @if (!empty($home['president']['photo_url']) || !empty($home['president']['name']))
                        <figcaption class="mt-10 flex flex-col items-center">
                            <div class="mx-auto mb-5 h-0.5 w-16 rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>

                            @if (!empty($home['president']['photo_url']))
                                <div class="h-20 w-20 overflow-hidden rounded-full bg-white shadow-md ring-2 ring-border sm:h-24 sm:w-24">
                                    <img src="{{ $home['president']['photo_url'] }}"
                                         alt="{{ $home['president']['name'] ?? '' }}"
                                         class="h-full w-full object-cover"
                                         loading="lazy">
                                </div>
                            @endif

                            @if (!empty($home['president']['name']))
                                <p class="mt-4 text-3xl text-brand-primary sm:text-4xl" style="font-family: 'Dancing Script', cursive;">
                                    {{ $home['president']['name'] }}
                                </p>
                            @endif

                            @if (!empty($home['president']['position']))
                                <p class="mt-1 text-sm font-medium text-text-muted">
                                    {{ $home['president']['position'] }}
                                </p>
                            @endif
                        </figcaption>
                    @endif
                </div>

                {{-- Large stylized closing quotation mark --}}
                <span aria-hidden="true"
                      class="pointer-events-none absolute bottom-0 right-4 select-none font-display text-[7rem] leading-none text-brand-secondary opacity-10 sm:right-8 sm:text-[10rem]">
                    &rdquo;
                </span>
            </figure>
        </div>
    </section>
