{{--
    The shared <head> for every tenant-facing (non-admin) page.

    Used by BOTH:
      - layouts/public.blade.php — the public visitor site
      - layouts/you.blade.php    — the signed-in member "You" app shell

    It is the single source of truth for the tenant chrome that both surfaces
    MUST agree on: the theme CSS-var cascade (--color-*), the tenant logo aspect
    ratio, the favicon, the SEO block, the Vite bundle (with the testing/no-build
    fallback) and the document title. Factoring it out is what lets layouts/you
    drop the footer + ticker + breadcrumbs + associates WITHOUT forking 60 lines
    of <head> that would then drift.

    Params (all optional, @include(..., [...])):
      - phosphor      : bool   — also load the Phosphor icon webfont. The You
                                 shell needs it: the member page bodies it hosts
                                 were written for layouts/dashboard (which loads
                                 Phosphor) and still use `<i class="ph ph-*">`
                                 glyphs (e.g. the image-cropper toolbar, the
                                 lifetime-membership badge). The public visitor
                                 site does NOT use Phosphor and must not pay for
                                 the two extra stylesheets.
      - titleFallback : string — document title when the page sets neither
                                 @section('title') nor a Livewire $title (the
                                 You shell feeds its SSOT sub-page label here so
                                 /dashboard/id-card stops rendering a bare org
                                 name).
      - private       : bool   — the page is signed-in-only (the You shell). Emits
                                 <meta name="robots" content="noindex,nofollow">
                                 and NO canonical / hreflang / og / twitter tags,
                                 so a private member page (/dashboard/invoices/1)
                                 never advertises its URL. layouts/dashboard
                                 emitted no SEO block at all; this preserves that
                                 now that the shell shares this <head>.
--}}
@php
    use App\Support\Settings\Settings;
    use App\Support\Theme\Theme;

    $phosphor = $phosphor ?? false;
    $titleFallback = $titleFallback ?? '';
    $private = $private ?? false;

    $locale = app()->getLocale();
    $orgName = Settings::get("org.name_{$locale}", Settings::get('org.name_en'));
    $theme = Theme::all();
    $themeColors = Theme::colors();
    $faviconUrl = $theme['theme.logo.favicon_path'] ?? asset('icons/favicon.png');
    // yieldContent returns content already escaped by Blade's inline @section('title', ...);
    // decode it so the {{ $fullTitle }} echo below applies exactly one canonical escape.
    // Livewire components pass titles via ->layout('layouts.public', ['title' => ...]) and
    // do not propagate @section directives through their slot, so honour $title first.
    $pageTitle = trim(html_entity_decode($__env->yieldContent('title'), ENT_QUOTES, 'UTF-8'));
    if ($pageTitle === '' && ! empty($title)) {
        $pageTitle = trim((string) $title);
    }
    if ($pageTitle === '') {
        $pageTitle = trim((string) $titleFallback);
    }
    $fullTitle = $pageTitle ? $pageTitle.' — '.$orgName : $orgName;
@endphp

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $fullTitle }}</title>
    <link rel="icon" type="image/png" href="{{ $faviconUrl }}">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=open-sans:400,500,600|dancing-script:700&display=swap" media="print" onload="this.media='all'">

    @if ($phosphor)
        <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/regular/style.css">
        <link rel="stylesheet" href="https://unpkg.com/@phosphor-icons/web@2.1.1/src/fill/style.css">
    @endif

    {{-- SEO Meta Tags — or, on a PRIVATE (signed-in, You-shell) page, nothing but
         noindex,nofollow: <x-seo.meta> would emit a canonical URL, hreflang
         alternates and og:/twitter: cards echoing a private path such as
         /dashboard/invoices/1. layouts/dashboard emitted no SEO block at all, and
         the shell must keep that property.

         The branch is written INLINE, on one line, ON PURPOSE: a multi-line
         @if/@else would add stray newlines to the public branch's output, and the
         public pages are byte-for-byte identical to main today (that is the
         review's regression tripwire). Public output must stay untouched, so the
         indent + trailing newline of the original <x-seo.meta> line are preserved
         exactly, and components/seo/meta.blade.php itself is NOT modified. --}}
    @if ($private)<meta name="robots" content="noindex,nofollow">@else<x-seo.meta :title="$seoTitle ?? null" :description="$seoDescription ?? null" :image="$seoImage ?? null" />@endif

    @hasSection('meta')
        @yield('meta')
    @endif

    {{-- Dynamic Theme Colors from Selected Palette --}}
    <style>
        :root {
            @foreach ($themeColors as $key => $value)
                --color-{{ $key }}: {{ $value }};
            @endforeach
            --logo-aspect-ratio: {{ Theme::logoAspectCss($theme['theme.logo.ratio'] ?? null) }};
        }
        [x-cloak] { display: none !important; }
        /* Offset in-page anchor jumps so they clear the sticky main header
           (--header-height, set by the nav variant scripts) plus any secondary
           sticky sub-nav. The 0px fallback covers a missing custom property. */
        html { scroll-padding-top: calc(var(--header-height, 0px) + 64px); }
    </style>

    @if (app()->environment('testing'))
        <style>
            body {
                font-family: 'Inter', ui-sans-serif, system-ui, sans-serif;
            }
        </style>
    @elseif (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif

    @stack('head')
</head>
