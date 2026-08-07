    {{-- President Message --}}
    <section data-section="president" class="relative bg-surface px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl">
            {{-- Fixed Title --}}
            <div class="mb-10 block text-center">
                <h2 class="font-display text-2xl font-bold leading-tight text-text sm:text-3xl lg:text-4xl">
                    {{ __('Message From The President') }}
                </h2>
                <div class="mt-3 h-1.5 w-32 rounded-full mx-auto" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
            </div>

            <div class="grid items-stretch gap-4 lg:grid-cols-[1fr_2fr] lg:gap-6">
                {{-- Left: Photo Card --}}
                <div class="mx-auto w-full max-w-sm lg:mx-0">
                    @if (!empty($home['president']['photo_url']))
                        <div class="h-full overflow-hidden rounded-2xl bg-white shadow-lg ring-1 ring-border">
                            <img src="{{ $home['president']['photo_url'] }}"
                                 alt="{{ $home['president']['name'] ?? '' }}"
                                 class="h-full w-full object-cover"
                                 loading="lazy">
                        </div>
                    @endif
                </div>

                {{-- Right: Message --}}
                <div>
                    @if (!empty($home['president']['body']))
                        <div class="relative flex h-full flex-col rounded-xl border border-border bg-white p-6 sm:p-8">
                            @include('public.home.sections.president.partials.read-more-body', ['body' => $home['president']['body']])

                            {{-- Signature inside card --}}
                            @if (!empty($home['president']['name']))
                                <div class="mt-6 pt-4 border-t border-border/50">
                                    <p class="text-2xl text-brand-primary sm:text-3xl" style="font-family: 'Dancing Script', cursive;">
                                        {{ $home['president']['name'] }}
                                    </p>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
