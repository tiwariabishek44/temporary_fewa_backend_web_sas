@props([
    // Per-tenant store links. Each button renders ONLY when its URL is set.
    'ios' => null,
    'android' => null,
    'apk' => null,
    // Optional primary CTA (backward-compat with default / image-left variants).
    'ctaUrl' => null,
    'ctaLabel' => null,
    // 'dark'  → near-black pills on white/surface backgrounds (default).
    // 'light' → white pills for use on the brand gradient / dark backgrounds.
    'tone' => 'dark',
])

@php
    $light = $tone === 'light';

    // Store badge pill. Dark tone uses the tenant's ink token (near-black);
    // light tone flips to a white pill so it stays legible on the gradient.
    $badgeClass = $light
        ? 'bg-white text-text shadow-md ring-1 ring-white/40 hover:shadow-lg'
        : 'bg-text text-white shadow-md hover:shadow-lg';

    // Direct-APK ghost (outlined) button.
    $ghostClass = $light
        ? 'border-2 border-white/40 text-white backdrop-blur-sm hover:border-white/70 hover:bg-white/10'
        : 'border-2 border-border text-text hover:border-brand-primary hover:text-brand-primary';

    // Optional primary CTA pill.
    $ctaClass = $light
        ? 'bg-white text-brand-primary shadow-lg hover:shadow-xl'
        : 'bg-brand-primary text-white shadow-md hover:shadow-lg';

    $hasAny = filled($ctaUrl) || filled($ios) || filled($android) || filled($apk);
@endphp

@if ($hasAny)
    <div data-store-badges data-tone="{{ $tone }}" class="flex flex-wrap items-center gap-3">
        {{-- Primary CTA (preserves the existing default / image-left behaviour) --}}
        @if (filled($ctaUrl))
            <a href="{{ $ctaUrl }}" target="_blank" rel="noopener"
               class="inline-flex items-center justify-center gap-2.5 rounded-xl px-7 py-3.5 text-sm font-bold transition-all hover:-translate-y-0.5 {{ $ctaClass }}">
                {{ $ctaLabel ?? __('home.actions.download_app') }}
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                </svg>
            </a>
        @endif

        {{-- Apple App Store badge --}}
        @if (filled($ios))
            <a href="{{ $ios }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-3 rounded-xl px-5 py-2.5 transition-all hover:-translate-y-0.5 {{ $badgeClass }}">
                <svg class="h-7 w-7 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M17.05 12.536c-.026-2.61 2.132-3.86 2.23-3.923-1.214-1.776-3.104-2.019-3.774-2.047-1.607-.163-3.135.945-3.95.945-.813 0-2.07-.921-3.404-.896-1.752.026-3.366 1.017-4.27 2.585-1.82 3.157-.466 7.83 1.302 10.394.864 1.256 1.895 2.665 3.246 2.615 1.302-.052 1.793-.842 3.366-.842 1.572 0 2.015.842 3.393.816 1.4-.026 2.286-1.28 3.14-2.541.99-1.457 1.397-2.868 1.421-2.941-.031-.014-2.73-1.048-2.756-4.16zM14.49 4.86c.72-.873 1.205-2.084 1.072-3.29-1.036.042-2.29.69-3.034 1.562-.667.774-1.25 2.008-1.093 3.19 1.157.09 2.335-.587 3.055-1.462z"/>
                </svg>
                <span class="flex flex-col text-left leading-none">
                    <span class="text-[10px] font-medium uppercase tracking-wide opacity-80">{{ __('home.mobile_app.badges.ios_prefix') }}</span>
                    <span class="text-sm font-bold">App Store</span>
                </span>
            </a>
        @endif

        {{-- Google Play badge --}}
        @if (filled($android))
            <a href="{{ $android }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-3 rounded-xl px-5 py-2.5 transition-all hover:-translate-y-0.5 {{ $badgeClass }}">
                <svg class="h-6 w-6 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path d="M3.6 2.1c-.26.27-.41.68-.41 1.21v17.38c0 .53.15.94.42 1.2l.06.06L13.4 12.2v-.24L3.66 2.05l-.06.05zM17.1 15.55l-3.2-3.2v-.24l3.2-3.2.07.04 3.79 2.16c1.08.61 1.08 1.62 0 2.24l-3.79 2.16-.07.04zM13.9 12.32l3.28 3.28-9.55 5.44c-.36.2-.7.22-1 .07l7.27-8.79zM6.63 2.9l9.55 5.43-3.28 3.28L5.63 2.82c.3-.15.64-.13 1 .08z"/>
                </svg>
                <span class="flex flex-col text-left leading-none">
                    <span class="text-[10px] font-medium uppercase tracking-wide opacity-80">{{ __('home.mobile_app.badges.android_prefix') }}</span>
                    <span class="text-sm font-bold">Google Play</span>
                </span>
            </a>
        @endif

        {{-- Direct APK download (ghost button) --}}
        @if (filled($apk))
            <a href="{{ $apk }}" target="_blank" rel="noopener"
               class="inline-flex items-center justify-center gap-2.5 rounded-xl px-6 py-3.5 text-sm font-bold transition-all hover:-translate-y-0.5 {{ $ghostClass }}">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0l-4-4m4 4l4-4M4 17v2a2 2 0 002 2h12a2 2 0 002-2v-2"/>
                </svg>
                {{ __('home.mobile_app.badges.apk') }}
            </a>
        @endif
    </div>
@endif
