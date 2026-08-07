    {{-- Values --}}
    @if (! empty($page['values']))
        <section data-section="values" class="relative bg-white px-4 py-10 sm:px-6 sm:py-14 lg:px-8 lg:py-16">
            {{-- Decorative Element --}}
            <div class="absolute left-0 bottom-0 h-96 w-96 -translate-x-1/3 translate-y-1/3 rounded-full bg-brand-secondary/5 blur-3xl"></div>

            <div class="relative mx-auto max-w-5xl">
                <div class="grid gap-8 sm:gap-10 lg:grid-cols-2">
                    <div class="space-y-4">
                        <h2 class="section-title text-left">{{ __('cms.about.sections.values') }}</h2>
                        <p class="text-base text-text-muted">{{ __('cms.about.copy.values_intro') }}</p>
                    </div>
                    <ul class="space-y-4">
                        @foreach ($page['values'] as $value)
                            <li class="card group flex items-start gap-3 p-4 transition-colors hover:bg-brand-primary/5">
                                <svg class="mt-0.5 h-5 w-5 flex-shrink-0 text-brand-primary" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"></path>
                                </svg>
                                <p class="text-sm leading-relaxed text-text">{{ $value['text'] }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </section>
    @endif
