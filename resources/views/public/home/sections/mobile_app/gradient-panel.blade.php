@if (!empty($home['mobile_app']['is_active']))
    @php
        $mobileApp = $home['mobile_app'];
        $mobileAppFeatures = [
            __('home.mobile_app.features.one_tap'),
            __('home.mobile_app.features.realtime'),
            __('home.mobile_app.features.bilingual'),
        ];
    @endphp
    {{-- Mobile App — gradient-panel: bold full-bleed brand-gradient band, light
         text, light-tone store badges, phone on the right. --}}
    <section data-section="mobile_app" class="relative px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-6xl">
            <div class="hero-gradient hero-pattern overflow-hidden rounded-3xl">
                <div class="relative grid items-center gap-8 p-8 text-white sm:p-10 lg:grid-cols-2 lg:gap-14 lg:p-14">
                    {{-- Content --}}
                    <div class="space-y-6">
                        <span class="inline-flex items-center gap-2 rounded-full bg-white/15 px-4 py-2 text-xs font-bold uppercase tracking-wider backdrop-blur-sm">
                            {{ __('home.mobile_app.eyebrow') }}
                        </span>

                        <div>
                            <h2 class="font-display text-3xl font-bold leading-tight sm:text-4xl lg:text-5xl">
                                {{ $mobileApp['title'] ?? __('home.sections.mobile_app') }}
                            </h2>
                            <div class="mt-3 h-1.5 w-24 rounded-full bg-white/70"></div>
                        </div>

                        @if (!empty($mobileApp['body']))
                            <p class="max-w-xl text-base leading-relaxed text-white/85 sm:text-lg">{{ $mobileApp['body'] }}</p>
                        @endif

                        <ul class="grid grid-cols-1 gap-x-6 gap-y-3 sm:grid-cols-2">
                            @foreach ($mobileAppFeatures as $feature)
                                <li class="flex items-center gap-2.5">
                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-white/20 text-white">
                                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                    </span>
                                    <span class="text-sm text-white/85 sm:text-base">{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>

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

                    {{-- Phone (desktop only). --}}
                    @if (!empty($mobileApp['image_url']))
                        <div class="order-last mx-auto hidden w-full max-w-xs lg:block">
                            <div class="aspect-[2/3] overflow-hidden rounded-[2rem] bg-white/10 shadow-2xl ring-2 ring-white/25 backdrop-blur-sm">
                                <img src="{{ $mobileApp['image_url'] }}"
                                     alt="{{ $mobileApp['image_alt'] ?? $mobileApp['title'] ?? __('home.sections.mobile_app') }}"
                                     class="h-full w-full object-cover" loading="lazy">
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endif
