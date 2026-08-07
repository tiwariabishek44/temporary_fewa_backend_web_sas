    @if (!empty($home['mobile_app']['is_active']))
        @php
            $mobileApp = $home['mobile_app'];
        @endphp
        {{-- Mobile App Section — minimal banner variant --}}
        <section data-section="mobile_app" class="relative px-4 py-10 sm:px-6 sm:py-12 lg:px-8">
            <div class="mx-auto max-w-6xl">
                <div class="relative overflow-hidden rounded-3xl border border-border bg-surface px-6 py-7 shadow-sm sm:px-9 sm:py-8"
                     style="background-image: linear-gradient(90deg, color-mix(in srgb, var(--color-brand-primary) 8%, transparent), color-mix(in srgb, var(--color-brand-secondary) 6%, transparent));">
                    <div class="flex flex-col gap-6 sm:flex-row sm:items-center sm:justify-between">
                        {{-- Left: icon + copy --}}
                        <div class="flex items-start gap-4 sm:items-center">
                            {{-- Small icon: app image if present, otherwise brand glyph --}}
                            <div class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-2xl bg-brand-primary text-white shadow-sm sm:h-14 sm:w-14">
                                @if (!empty($mobileApp['image_url']))
                                    <img src="{{ $mobileApp['image_url'] }}" alt="{{ $mobileApp['image_alt'] ?? $mobileApp['title'] }}" class="h-full w-full object-cover" loading="lazy">
                                @else
                                    <svg class="h-6 w-6 sm:h-7 sm:w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <rect x="7" y="2" width="10" height="20" rx="2.5"></rect>
                                        <path stroke-linecap="round" d="M11 18.5h2"></path>
                                    </svg>
                                @endif
                            </div>

                            <div class="space-y-1.5">
                                <span class="inline-block text-[11px] font-bold uppercase tracking-wider text-brand-primary">
                                    {{ __('home.sections.mobile_app') }}
                                </span>
                                @if (!empty($mobileApp['title']))
                                    <h2 class="font-display text-xl font-bold leading-snug text-text sm:text-2xl">
                                        {{ $mobileApp['title'] }}
                                    </h2>
                                @endif
                                @if (!empty($mobileApp['body']))
                                    <p class="max-w-md text-sm leading-relaxed text-text-muted">
                                        {{ $mobileApp['body'] }}
                                    </p>
                                @endif
                            </div>
                        </div>

                        {{-- Right: inline actions --}}
                        <div class="sm:shrink-0">
                            <x-public.store-badges
                                :ctaUrl="$mobileApp['cta_url'] ?? null"
                                :ctaLabel="$mobileApp['cta_label'] ?? null"
                                :ios="$mobileApp['ios_url'] ?? null"
                                :android="$mobileApp['android_url'] ?? null"
                                :apk="$mobileApp['apk_url'] ?? null" />
                        </div>
                    </div>
                </div>
            </div>
        </section>
    @endif
