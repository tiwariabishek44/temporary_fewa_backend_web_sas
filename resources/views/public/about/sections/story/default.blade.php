    {{-- Our Story - 2 Column Layout --}}
    <section data-section="story" class="relative bg-white px-4 py-10 sm:px-6 sm:py-14 lg:px-8 lg:py-16">
        {{-- Decorative Element --}}
        <div class="absolute right-0 top-0 h-96 w-96 -translate-y-1/3 translate-x-1/3 rounded-full bg-brand-primary/5 blur-3xl"></div>

        <div class="relative mx-auto max-w-7xl">
            <div class="grid gap-8 sm:gap-10 lg:grid-cols-2 lg:gap-12">
                {{-- LEFT: Content --}}
                <div class="space-y-6">
                    <span class="chip-primary">
                        <span class="h-1.5 w-1.5 rounded-full bg-brand-primary"></span>
                        <p class="text-sm font-bold uppercase tracking-wider text-brand-primary">Our Story</p>
                    </span>
                    <h2 class="section-title text-left">{{ $page['story']['title'] }}</h2>
                    <p class="text-base leading-relaxed text-text-muted">{{ $page['story']['body'] }}</p>
                </div>
                {{-- RIGHT: Image --}}
                <div class="flex items-center">
                    <div class="card-featured relative aspect-square w-full">
                        <img src="{{ $page['story']['image_url'] }}" alt="{{ $page['story']['image_alt'] ?? $page['story']['title'] }}" class="h-full w-full object-cover" loading="lazy">
                        {{-- Decorative corner --}}
                        <div class="absolute -bottom-2 -left-2 h-24 w-24 rounded-full bg-brand-accent/20 blur-2xl"></div>
                    </div>
                </div>
            </div>
        </div>
    </section>
