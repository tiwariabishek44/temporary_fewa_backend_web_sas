    {{-- Mottos --}}
    @if (! empty($page['mottos']))
        <section data-section="mottos" class="bg-surface px-4 py-10 sm:px-6 sm:py-14 lg:px-8 lg:py-16">
            <div class="mx-auto max-w-7xl space-y-8 sm:space-y-10">
                <div class="section-header">
                    <h2 class="section-title">{{ __('cms.about.sections.motto') }}</h2>
                    <p class="section-subtitle">{{ __('cms.about.copy.motto_intro') }}</p>
                </div>
                <div class="grid gap-5 sm:grid-cols-2 sm:gap-6 lg:grid-cols-4">
                    @foreach ($page['mottos'] as $motto)
                        <article class="card-hover group relative p-6">
                            <div class="mb-4 flex h-12 w-12 items-center justify-center rounded-lg bg-brand-primary/10">
                                <svg class="h-6 w-6 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"></path>
                                </svg>
                            </div>
                            <h3 class="font-display text-lg font-bold text-text">{{ $motto['title'] }}</h3>
                            <p class="mt-2 text-sm leading-relaxed text-text-muted">{{ $motto['description'] }}</p>
                            {{-- Decorative accent line --}}
                            <div class="absolute bottom-0 left-0 h-1 w-0 bg-brand-primary transition-all duration-300 group-hover:w-full"></div>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
