    {{-- FAQs --}}
    @if (! empty($page['faqs']))
        <section data-section="faqs" class="bg-surface px-4 py-10 sm:px-6 sm:py-14 lg:px-8 lg:py-16">
            <div class="mx-auto max-w-4xl space-y-6 sm:space-y-8">
                <h2 class="section-header">
                    <span class="section-title">{{ __('cms.about.sections.faq') }}</span>
                </h2>
                <div class="space-y-4">
                    @foreach ($page['faqs'] as $faq)
                        <details class="card group" @if ($loop->first) open @endif>
                            <summary class="flex cursor-pointer items-center justify-between gap-3 px-6 py-5 text-left font-semibold text-text transition-colors hover:bg-surface">
                                {{ $faq['question'] }}
                                <svg class="h-5 w-5 flex-shrink-0 text-brand-primary transition-transform group-open:rotate-180" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </summary>
                            <div class="border-t border-border bg-surface px-6 py-5 text-sm leading-relaxed text-text-muted">
                                {{ $faq['answer'] }}
                            </div>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
