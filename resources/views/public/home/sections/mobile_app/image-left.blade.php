    @if (!empty($home['mobile_app']['is_active']))
        @php
            $mobileApp = $home['mobile_app'];
        @endphp
        {{-- Mobile App Section — image-left variant --}}
        <section data-section="mobile_app" class="relative overflow-hidden px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
            <div class="mx-auto max-w-6xl">
                <div class="hero-gradient hero-pattern overflow-hidden rounded-3xl">
                    <div class="relative grid items-center gap-8 p-8 sm:p-10 lg:grid-cols-[auto_1fr] lg:gap-14 lg:p-14">
                        {{-- Image (left on desktop, hidden on mobile so content leads) --}}
                        @if (!empty($mobileApp['image_url']))
                            <div class="relative order-2 mx-auto hidden lg:order-1 lg:flex lg:h-72 lg:w-72 xl:h-80 xl:w-80">
                                <div class="relative flex h-full w-full items-center justify-center overflow-hidden rounded-2xl bg-white/10 shadow-2xl backdrop-blur-sm ring-2 ring-white/20">
                                    <img src="{{ $mobileApp['image_url'] }}" alt="{{ $mobileApp['image_alt'] ?? $mobileApp['title'] }}" class="h-full w-full object-cover" loading="lazy">
                                </div>
                            </div>
                        @endif

                        {{-- Content --}}
                        <div class="order-1 space-y-6 text-white lg:order-2">
                            <div class="inline-flex items-center gap-2 rounded-full bg-white/15 px-4 py-2 text-xs font-bold uppercase tracking-wider backdrop-blur-sm">
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 20 20">
                                    <path d="M2 3a1 1 0 011-1h2.153a1 1 0 01.986.836l.74 4.435a1 1 0 01-.54 1.06l-1.548.773a11.037 11.037 0 006.105 6.105l.774-1.548a1 1 0 011.059-.54l4.435.74a1 1 0 01.836.986V17a1 1 0 01-1 1h-2C7.82 18 2 12.18 2 5V3z"></path>
                                </svg>
                                {{ __('home.sections.mobile_app') }}
                            </div>

                            @if (!empty($mobileApp['title']))
                                <h2 class="font-display text-3xl font-bold leading-tight sm:text-4xl lg:text-5xl">
                                    {{ $mobileApp['title'] }}
                                </h2>
                            @endif

                            @if (!empty($mobileApp['body']))
                                <p class="max-w-xl text-base leading-relaxed text-white/85 sm:text-lg">
                                    {{ $mobileApp['body'] }}
                                </p>
                            @endif

                            <div class="pt-2">
                                <x-public.store-badges
                                    tone="light"
                                    :ctaUrl="$mobileApp['cta_url'] ?? null"
                                    :ctaLabel="$mobileApp['cta_label'] ?? null"
                                    :ios="$mobileApp['ios_url'] ?? null"
                                    :android="$mobileApp['android_url'] ?? null"
                                    :apk="$mobileApp['apk_url'] ?? null" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif
