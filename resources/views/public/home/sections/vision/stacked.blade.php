    {{-- Vision, Mission & Objectives — Stacked alternating bands variant --}}
    @if (!empty($home['vision']['vision']) || !empty($home['vision']['mission']) || !empty($home['vision']['objectives']))
        <section data-section="vision" class="bg-surface">
            {{-- Vision --}}
            @if (!empty($home['vision']['vision']))
                <div class="bg-white px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                    <div class="mx-auto flex max-w-7xl flex-col items-start gap-8 md:flex-row md:items-center md:gap-12">
                        <div class="flex shrink-0 items-center gap-5 md:w-1/3 md:flex-col md:items-start">
                            <div class="flex h-16 w-16 items-center justify-center rounded-2xl text-white shadow-md" style="background: linear-gradient(135deg, var(--color-brand-primary), var(--color-brand-secondary));">
                                <svg class="h-8 w-8" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                            </div>
                            <h3 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('home.sections.vision') }}</h3>
                        </div>
                        <p class="text-lg leading-relaxed text-text-muted text-justify md:w-2/3">{{ $home['vision']['vision'] }}</p>
                    </div>
                </div>
            @endif

            {{-- Mission (alternating: reversed on desktop, tinted band) --}}
            @if (!empty($home['vision']['mission']))
                <div class="bg-surface px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                    <div class="mx-auto flex max-w-7xl flex-col items-start gap-8 md:flex-row-reverse md:items-center md:gap-12">
                        <div class="flex shrink-0 items-center gap-5 md:w-1/3 md:flex-col md:items-end md:text-right">
                            <div class="flex h-16 w-16 items-center justify-center rounded-2xl text-white shadow-md" style="background: linear-gradient(135deg, var(--color-brand-secondary), var(--color-brand-primary));">
                                <svg class="h-8 w-8" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v1.5M3 21v-6m0 0 2.77-.693a9 9 0 0 1 6.208.682l.108.054a9 9 0 0 0 6.086.71l3.114-.732a48.524 48.524 0 0 1-.005-10.499l-3.11.732a9 9 0 0 1-6.085-.711l-.108-.054a9 9 0 0 0-6.208-.682L3 4.5M3 15V4.5" />
                                </svg>
                            </div>
                            <h3 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('home.sections.mission') }}</h3>
                        </div>
                        <p class="text-lg leading-relaxed text-text-muted text-justify md:w-2/3 md:text-right">{{ $home['vision']['mission'] }}</p>
                    </div>
                </div>
            @endif

            {{-- Objectives --}}
            @if (!empty($home['vision']['objectives']))
                <div class="bg-white px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
                    <div class="mx-auto flex max-w-7xl flex-col items-start gap-8 md:flex-row md:items-center md:gap-12">
                        <div class="flex shrink-0 items-center gap-5 md:w-1/3 md:flex-col md:items-start">
                            <div class="flex h-16 w-16 items-center justify-center rounded-2xl text-white shadow-md" style="background: linear-gradient(135deg, var(--color-brand-primary), var(--color-brand-secondary));">
                                <svg class="h-8 w-8" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                            </div>
                            <h3 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('home.sections.objectives') }}</h3>
                        </div>
                        <p class="text-lg leading-relaxed text-text-muted text-justify md:w-2/3">{{ $home['vision']['objectives'] }}</p>
                    </div>
                </div>
            @endif
        </section>
    @endif
