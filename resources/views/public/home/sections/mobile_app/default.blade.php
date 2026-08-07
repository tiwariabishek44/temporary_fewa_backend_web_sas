    @if (!empty($home['mobile_app']['is_active']))
        @php
            $mobileApp = $home['mobile_app'];
            $mobileAppFeatures = [
                __('home.mobile_app.features.one_tap'),
                __('home.mobile_app.features.realtime'),
                __('home.mobile_app.features.bilingual'),
            ];
        @endphp
        {{-- Mobile App Section — clean white, full-width, portrait 2:3 screenshot --}}
        <section data-section="mobile_app" class="relative w-full bg-white px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
            <div class="mx-auto max-w-6xl">
                <div class="grid items-center gap-10 lg:grid-cols-2 lg:gap-16">
                    {{-- Content --}}
                    <div class="space-y-6">
                        {{-- Heading + gold→blue gradient underline --}}
                        <div class="block">
                            <h2 class="font-display text-2xl font-bold leading-tight text-text sm:text-3xl lg:text-4xl text-center">
                                {{ $mobileApp['title'] ?? __('home.sections.mobile_app') }}
                            </h2>
                            <div class="mt-3 h-1.5 w-32 rounded-full mx-auto" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>
                        </div>

                        @if (!empty($mobileApp['body']))
                            <p class="max-w-xl text-base leading-relaxed text-text-muted sm:text-lg">
                                {{ $mobileApp['body'] }}
                            </p>
                        @endif

                        {{-- Feature checklist (2 columns) --}}
                        <ul class="grid grid-cols-1 gap-x-6 gap-y-3 pt-1 sm:grid-cols-2">
                            @foreach ($mobileAppFeatures as $feature)
                                <li class="flex items-center gap-2.5">
                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-white"
                                          style="background: var(--color-brand-primary);">
                                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                        </svg>
                                    </span>
                                    <span class="text-sm text-text-muted sm:text-base">{{ $feature }}</span>
                                </li>
                            @endforeach
                        </ul>

                        {{-- Download CTAs. On mobile the big portrait below is hidden;
                             a compact app logo sits inline on the same row as the
                             download buttons so the block reads tight, not bulky. --}}
                        <div class="flex items-center gap-4 pt-2">
                            @if (!empty($mobileApp['image_url']))
                                <img src="{{ $mobileApp['image_url'] }}"
                                     alt="{{ $mobileApp['image_alt'] ?? $mobileApp['title'] ?? __('home.sections.mobile_app') }}"
                                     class="h-20 w-20 shrink-0 rounded-2xl object-contain p-1.5 shadow-sm ring-1 ring-border/60 lg:hidden"
                                     loading="lazy">
                            @endif
                        <div class="flex-1">
                            <x-public.store-badges
                                :ctaUrl="$mobileApp['cta_url'] ?? null"
                                :ctaLabel="$mobileApp['cta_label'] ?? null"
                                :ios="$mobileApp['ios_url'] ?? null"
                                :android="$mobileApp['android_url'] ?? null"
                                :apk="$mobileApp['apk_url'] ?? null" />
                        </div>
                        </div>
                    </div>

                    {{-- Phone screenshot — portrait 2:3. Desktop only: on mobile the
                         compact logo above (inline with the buttons) stands in for it. --}}
                    @if (!empty($mobileApp['image_url']))
                        <div class="order-last mx-auto hidden w-full lg:block lg:max-w-sm">
                            <div class="aspect-[2/3] overflow-hidden rounded-3xl">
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
