    {{-- Vision, Mission & Objectives — Cards variant (fixed-height + inline "View more") --}}
    @if (!empty($home['vision']['vision']) || !empty($home['vision']['mission']) || !empty($home['vision']['objectives']))
        <section data-section="vision" class="relative bg-surface px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
            <div class="mx-auto max-w-7xl">
                {{-- Heading + gold→blue gradient underline (reused section-heading pattern) --}}
                <div class="mb-10 inline-block">
                    <h2 class="font-display text-3xl font-bold leading-tight text-text sm:text-4xl">
                        {{ __('home.sections.vision_mission_objectives') }}
                    </h2>
                    <div class="mt-3 h-1.5 w-full rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
                </div>

                <div class="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-3 lg:gap-8">
                    {{-- Vision --}}
                    @if (!empty($home['vision']['vision']))
                        <article class="flex flex-col rounded-2xl border border-border bg-white p-7 shadow-sm transition-shadow duration-300 hover:shadow-md sm:p-8">
                            {{-- Circular light-gold icon badge: eye --}}
                            <div class="mb-6 flex h-14 w-14 items-center justify-center rounded-full"
                                 style="background: color-mix(in srgb, var(--color-brand-primary) 12%, white);">
                                <svg class="h-7 w-7" style="color: var(--color-brand-primary);" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                            </div>
                            <h3 class="mb-3 font-display text-xl font-bold text-text sm:text-2xl">{{ __('home.sections.vision') }}</h3>
                            <p id="vision-body-vision"
                               class="text-base leading-relaxed text-text-muted transition-all duration-300">{{ $home['vision']['vision'] }}</p>
                            <button type="button"
                                    data-vision-toggle
                                    aria-expanded="false"
                                    aria-controls="vision-body-vision"
                                    class="mt-4 hidden items-center gap-1 self-start text-sm font-bold transition-colors"
                                    style="color: var(--color-brand-primary);">
                                <span class="js-more">{{ __('home.actions.view_more') }}</span>
                                <span class="js-less hidden">{{ __('home.actions.view_less') }}</span>
                                <svg class="h-4 w-4 transition-transform duration-300" data-vision-chevron fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </button>
                        </article>
                    @endif

                    {{-- Mission --}}
                    @if (!empty($home['vision']['mission']))
                        <article class="flex flex-col rounded-2xl border border-border bg-white p-7 shadow-sm transition-shadow duration-300 hover:shadow-md sm:p-8">
                            {{-- Circular light-gold icon badge: flag --}}
                            <div class="mb-6 flex h-14 w-14 items-center justify-center rounded-full"
                                 style="background: color-mix(in srgb, var(--color-brand-primary) 12%, white);">
                                <svg class="h-7 w-7" style="color: var(--color-brand-primary);" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 3v1.5M3 21v-6m0 0 2.77-.693a9 9 0 0 1 6.208.682l.108.054a9 9 0 0 0 6.086.71l3.114-.732a48.524 48.524 0 0 1-.005-10.499l-3.11.732a9 9 0 0 1-6.085-.711l-.108-.054a9 9 0 0 0-6.208-.682L3 4.5M3 15V4.5" />
                                </svg>
                            </div>
                            <h3 class="mb-3 font-display text-xl font-bold text-text sm:text-2xl">{{ __('home.sections.mission') }}</h3>
                            <p id="vision-body-mission"
                               class="text-base leading-relaxed text-text-muted transition-all duration-300">{{ $home['vision']['mission'] }}</p>
                            <button type="button"
                                    data-vision-toggle
                                    aria-expanded="false"
                                    aria-controls="vision-body-mission"
                                    class="mt-4 hidden items-center gap-1 self-start text-sm font-bold transition-colors"
                                    style="color: var(--color-brand-primary);">
                                <span class="js-more">{{ __('home.actions.view_more') }}</span>
                                <span class="js-less hidden">{{ __('home.actions.view_less') }}</span>
                                <svg class="h-4 w-4 transition-transform duration-300" data-vision-chevron fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </button>
                        </article>
                    @endif

                    {{-- Objectives --}}
                    @if (!empty($home['vision']['objectives']))
                        <article class="flex flex-col rounded-2xl border border-border bg-white p-7 shadow-sm transition-shadow duration-300 hover:shadow-md sm:p-8">
                            {{-- Circular light-gold icon badge: check-circle --}}
                            <div class="mb-6 flex h-14 w-14 items-center justify-center rounded-full"
                                 style="background: color-mix(in srgb, var(--color-brand-primary) 12%, white);">
                                <svg class="h-7 w-7" style="color: var(--color-brand-primary);" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                            </div>
                            <h3 class="mb-3 font-display text-xl font-bold text-text sm:text-2xl">{{ __('home.sections.objectives') }}</h3>
                            <p id="vision-body-objectives"
                               class="text-base leading-relaxed text-text-muted transition-all duration-300">{{ $home['vision']['objectives'] }}</p>
                            <button type="button"
                                    data-vision-toggle
                                    aria-expanded="false"
                                    aria-controls="vision-body-objectives"
                                    class="mt-4 hidden items-center gap-1 self-start text-sm font-bold transition-colors"
                                    style="color: var(--color-brand-primary);">
                                <span class="js-more">{{ __('home.actions.view_more') }}</span>
                                <span class="js-less hidden">{{ __('home.actions.view_less') }}</span>
                                <svg class="h-4 w-4 transition-transform duration-300" data-vision-chevron fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </button>
                        </article>
                    @endif
                </div>
            </div>
        </section>

        @push('scripts')
        <script>
        document.addEventListener('DOMContentLoaded', () => {
            // Progressive enhancement: bodies render full (no-JS shows everything).
            // On load we clamp each body and reveal its toggle only if the text actually overflows.
            document.querySelectorAll('[data-vision-toggle]').forEach((btn) => {
                const body = document.getElementById(btn.getAttribute('aria-controls'));
                if (!body) return;

                const moreLabel = btn.querySelector('.js-more');
                const lessLabel = btn.querySelector('.js-less');
                const chevron = btn.querySelector('[data-vision-chevron]');

                // Clamp at rest so cards stay equal height.
                body.classList.add('line-clamp-5');

                // Only surface the toggle when the clamped text is actually truncated.
                if (body.scrollHeight <= body.clientHeight + 1) {
                    body.classList.remove('line-clamp-5');
                    return;
                }

                btn.classList.remove('hidden');
                btn.classList.add('inline-flex');

                btn.addEventListener('click', () => {
                    const expanded = btn.getAttribute('aria-expanded') === 'true';
                    btn.setAttribute('aria-expanded', String(!expanded));
                    body.classList.toggle('line-clamp-5', expanded);
                    body.classList.toggle('line-clamp-none', !expanded);
                    moreLabel?.classList.toggle('hidden', !expanded);
                    lessLabel?.classList.toggle('hidden', expanded);
                    chevron?.classList.toggle('rotate-180', !expanded);
                });
            });
        });
        </script>
        @endpush
    @endif
