@if (!empty($home['mobile_app']['is_active']))
    @php
        $mobileApp = $home['mobile_app'];
        $mobileAppFeatures = [
            __('home.mobile_app.features.one_tap'),
            __('home.mobile_app.features.realtime'),
            __('home.mobile_app.features.bilingual'),
        ];
    @endphp
    {{-- Mobile App — showcase: content + badges left, floating tilted phone with a
         soft brand glow on the right. Clean white/surface section. --}}
    <section data-section="mobile_app" class="relative w-full overflow-hidden bg-white px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-6xl">
            <div class="grid items-center gap-10 lg:grid-cols-2 lg:gap-16">
                {{-- Content --}}
                <div class="space-y-6">
                    <span class="inline-flex items-center gap-2 rounded-full bg-brand-primary/10 px-4 py-1.5 text-xs font-bold uppercase tracking-wider text-brand-primary">
                        {{ __('home.mobile_app.eyebrow') }}
                    </span>

                    <div>
                        <h2 class="font-display text-3xl font-bold leading-tight text-text sm:text-4xl">
                            {{ $mobileApp['title'] ?? __('home.sections.mobile_app') }}
                        </h2>
                        <div class="mt-3 h-1.5 w-24 rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
                    </div>

                    @if (!empty($mobileApp['body']))
                        <p class="max-w-xl text-base leading-relaxed text-text-muted sm:text-lg">{{ $mobileApp['body'] }}</p>
                    @endif

                    <ul class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                        @foreach ($mobileAppFeatures as $feature)
                            <li class="flex items-center gap-2.5">
                                <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-white" style="background: var(--color-brand-primary);">
                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                    </svg>
                                </span>
                                <span class="text-sm text-text-muted sm:text-base">{{ $feature }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <div class="pt-2">
                        <x-public.store-badges
                            :ctaUrl="$mobileApp['cta_url'] ?? null"
                            :ctaLabel="$mobileApp['cta_label'] ?? null"
                            :ios="$mobileApp['ios_url'] ?? null"
                            :android="$mobileApp['android_url'] ?? null"
                            :apk="$mobileApp['apk_url'] ?? null" />
                    </div>
                </div>

                {{-- Floating tilted phone with brand glow (desktop only). --}}
                @if (!empty($mobileApp['image_url']))
                    <div class="relative order-first mx-auto hidden w-full max-w-sm lg:order-last lg:block">
                        <div class="pointer-events-none absolute inset-0 blur-3xl"
                             style="background: radial-gradient(closest-side, color-mix(in srgb, var(--color-brand-primary) 35%, transparent), transparent);"></div>
                        <div class="relative aspect-[2/3] -rotate-3 overflow-hidden rounded-[2rem] shadow-2xl ring-1 ring-border/50 transition-transform duration-500 hover:rotate-0">
                            <img src="{{ $mobileApp['image_url'] }}"
                                 alt="{{ $mobileApp['image_alt'] ?? $mobileApp['title'] ?? __('home.sections.mobile_app') }}"
                                 class="h-full w-full object-cover" loading="lazy">
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>
@endif
