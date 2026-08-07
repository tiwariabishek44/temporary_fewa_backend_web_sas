@if (!empty($home['mobile_app']['is_active']))
    @php
        $mobileApp = $home['mobile_app'];
    @endphp
    {{-- Mobile App — spotlight: symmetric, centered eyebrow/heading/subtitle +
         centered store badges, with one centered phone beneath a soft glow. --}}
    <section data-section="mobile_app" class="relative w-full overflow-hidden bg-white px-4 py-16 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-3xl text-center">
            <span class="inline-flex items-center gap-2 rounded-full bg-brand-primary/10 px-4 py-1.5 text-xs font-bold uppercase tracking-wider text-brand-primary">
                {{ __('home.mobile_app.eyebrow') }}
            </span>

            <h2 class="mt-5 font-display text-3xl font-bold leading-tight text-text sm:text-4xl lg:text-5xl">
                {{ $mobileApp['title'] ?? __('home.sections.mobile_app') }}
            </h2>
            <div class="mx-auto mt-4 h-1.5 w-24 rounded-full" style="background: linear-gradient(to right, var(--color-brand-primary), var(--color-brand-secondary));"></div>

            @if (!empty($mobileApp['body']))
                <p class="mx-auto mt-5 max-w-2xl text-base leading-relaxed text-text-muted sm:text-lg">{{ $mobileApp['body'] }}</p>
            @endif

            <div class="mt-8 flex justify-center">
                <x-public.store-badges
                    :ctaUrl="$mobileApp['cta_url'] ?? null"
                    :ctaLabel="$mobileApp['cta_label'] ?? null"
                    :ios="$mobileApp['ios_url'] ?? null"
                    :android="$mobileApp['android_url'] ?? null"
                    :apk="$mobileApp['apk_url'] ?? null" />
            </div>
        </div>

        {{-- Centered phone with a soft brand glow. --}}
        @if (!empty($mobileApp['image_url']))
            <div class="relative mx-auto mt-12 w-full max-w-[15rem] sm:max-w-xs">
                <div class="pointer-events-none absolute inset-0 blur-3xl"
                     style="background: radial-gradient(closest-side, color-mix(in srgb, var(--color-brand-primary) 30%, transparent), transparent);"></div>
                <div class="relative aspect-[2/3] overflow-hidden rounded-[2rem] shadow-2xl ring-1 ring-border/50">
                    <img src="{{ $mobileApp['image_url'] }}"
                         alt="{{ $mobileApp['image_alt'] ?? $mobileApp['title'] ?? __('home.sections.mobile_app') }}"
                         class="h-full w-full object-cover" loading="lazy">
                </div>
            </div>
        @endif
    </section>
@endif
