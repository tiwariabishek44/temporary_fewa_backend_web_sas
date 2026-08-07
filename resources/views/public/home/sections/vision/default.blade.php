    {{-- Vision, Mission & Objectives --}}
    {{-- Colors follow the tenant theme via --color-brand-primary (same pattern as
         the `cards` and `stacked` variants). This is a dark accent band: the
         background is a very dark tint of the brand color, and the icons,
         headings and body text are the brand color / a light brand tint. The
         var resolves against the global theme or a per-section override
         (see components/public/section-scope.blade.php). --}}
    @if (!empty($home['vision']['vision']) || !empty($home['vision']['mission']) || !empty($home['vision']['objectives']))
        <section data-section="vision" class="relative min-h-[273px] bg-fixed px-4 py-16 sm:px-6 sm:py-20 lg:px-8" style="background-color: color-mix(in srgb, var(--color-brand-primary) 12%, #000);">
            <div class="mx-auto max-w-7xl">
                <div class="flex flex-col justify-between gap-10 md:flex-row">
                    {{-- Vision --}}
                    @if (!empty($home['vision']['vision']))
                        <div class="flex flex-1 flex-col text-left">
                            <div class="mb-5 self-center flex h-16 w-16 items-center justify-center rounded-full border-2" style="border-color: color-mix(in srgb, var(--color-brand-primary) 30%, transparent); background-color: color-mix(in srgb, var(--color-brand-primary) 10%, transparent);">
                                <svg class="h-8 w-8" style="color: color-mix(in srgb, var(--color-brand-primary) 70%, white);" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                            </div>
                            <h3 class="mb-4 self-center font-display text-xl font-bold sm:text-2xl" style="color: color-mix(in srgb, var(--color-brand-primary) 70%, white);">{{ __('home.sections.vision') }}</h3>
                            <p class="text-base leading-relaxed text-justify" style="color: color-mix(in srgb, var(--color-brand-primary) 18%, white);">{{ $home['vision']['vision'] }}</p>
                        </div>
                    @endif

                    {{-- Mission --}}
                    @if (!empty($home['vision']['mission']))
                        <div class="flex flex-1 flex-col text-left">
                            <div class="mb-5 self-center flex h-16 w-16 items-center justify-center rounded-full border-2" style="border-color: color-mix(in srgb, var(--color-brand-primary) 30%, transparent); background-color: color-mix(in srgb, var(--color-brand-primary) 10%, transparent);">
                                <svg class="h-8 w-8" style="color: color-mix(in srgb, var(--color-brand-primary) 70%, white);" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v1.5M3 21v-6m0 0 2.77-.693a9 9 0 0 1 6.208.682l.108.054a9 9 0 0 0 6.086.71l3.114-.732a48.524 48.524 0 0 1-.005-10.499l-3.11.732a9 9 0 0 1-6.085-.711l-.108-.054a9 9 0 0 0-6.208-.682L3 4.5M3 15V4.5" />
                                </svg>
                            </div>
                            <h3 class="mb-4 self-center font-display text-xl font-bold sm:text-2xl" style="color: color-mix(in srgb, var(--color-brand-primary) 70%, white);">{{ __('home.sections.mission') }}</h3>
                            <p class="text-base leading-relaxed text-justify" style="color: color-mix(in srgb, var(--color-brand-primary) 18%, white);">{{ $home['vision']['mission'] }}</p>
                        </div>
                    @endif

                    {{-- Objectives --}}
                    @if (!empty($home['vision']['objectives']))
                        <div class="flex flex-1 flex-col text-left">
                            <div class="mb-5 self-center flex h-16 w-16 items-center justify-center rounded-full border-2" style="border-color: color-mix(in srgb, var(--color-brand-primary) 30%, transparent); background-color: color-mix(in srgb, var(--color-brand-primary) 10%, transparent);">
                                <svg class="h-8 w-8" style="color: color-mix(in srgb, var(--color-brand-primary) 70%, white);" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                            </div>
                            <h3 class="mb-4 self-center font-display text-xl font-bold sm:text-2xl" style="color: color-mix(in srgb, var(--color-brand-primary) 70%, white);">{{ __('home.sections.objectives') }}</h3>
                            <p class="text-base leading-relaxed text-justify" style="color: color-mix(in srgb, var(--color-brand-primary) 18%, white);">{{ $home['vision']['objectives'] }}</p>
                        </div>
                    @endif
                </div>
            </div>
        </section>
    @endif
