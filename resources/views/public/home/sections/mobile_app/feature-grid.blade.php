@if (!empty($home['mobile_app']['is_active']))
    @php
        $mobileApp = $home['mobile_app'];
        $mobileAppCards = [
            ['icon' => 'tap', 'title' => __('home.mobile_app.cards.one_tap.title'), 'text' => __('home.mobile_app.cards.one_tap.text')],
            ['icon' => 'bell', 'title' => __('home.mobile_app.cards.realtime.title'), 'text' => __('home.mobile_app.cards.realtime.text')],
            ['icon' => 'globe', 'title' => __('home.mobile_app.cards.bilingual.title'), 'text' => __('home.mobile_app.cards.bilingual.text')],
        ];
    @endphp
    {{-- Mobile App — feature-grid: benefits rendered as icon cards, phone right. --}}
    <section data-section="mobile_app" class="relative w-full overflow-hidden bg-white px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-6xl">
            <div class="grid items-center gap-10 lg:grid-cols-[1.3fr_1fr] lg:gap-16">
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

                    {{-- Benefit cards --}}
                    <div class="grid gap-4 sm:grid-cols-3">
                        @foreach ($mobileAppCards as $card)
                            <div class="rounded-2xl border border-border bg-surface p-5 shadow-sm transition-all hover:-translate-y-0.5 hover:shadow-md">
                                <span class="flex h-11 w-11 items-center justify-center rounded-xl text-white shadow-sm" style="background: var(--color-brand-primary);">
                                    @switch($card['icon'])
                                        @case('tap')
                                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.042 21.672 13.684 16.6m0 0-2.51 2.225.569-9.47 5.227 7.917-3.286-.672ZM12 2.25V4.5m5.834.166-1.591 1.591M20.25 10.5H18M7.757 14.743l-1.59 1.59M6 10.5H3.75m4.007-4.243-1.59-1.59" />
                                            </svg>
                                            @break
                                        @case('bell')
                                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0" />
                                            </svg>
                                            @break
                                        @case('globe')
                                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0 0a8.949 8.949 0 0 0 4.951-1.488A3.987 3.987 0 0 0 13 16h-2a3.987 3.987 0 0 0-3.951 3.512A8.949 8.949 0 0 0 12 21Zm0-8a3 3 0 1 1 0-6 3 3 0 0 1 0 6Z" />
                                            </svg>
                                            @break
                                    @endswitch
                                </span>
                                <h3 class="mt-4 text-sm font-bold text-text sm:text-base">{{ $card['title'] }}</h3>
                                <p class="mt-1.5 text-xs leading-relaxed text-text-muted sm:text-sm">{{ $card['text'] }}</p>
                            </div>
                        @endforeach
                    </div>

                    <div class="pt-2">
                        <x-public.store-badges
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
                        <div class="aspect-[2/3] overflow-hidden rounded-[2rem] shadow-2xl ring-1 ring-border/60">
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
