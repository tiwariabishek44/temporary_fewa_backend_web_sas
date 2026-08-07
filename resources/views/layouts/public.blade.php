{{--
    The public visitor site layout: navbar → ticker → breadcrumbs → content →
    associates → FOOTER → bottom bar.

    Its signed-in sibling, layouts/you.blade.php, keeps the navbar + the same
    bottom bar but drops the ticker/breadcrumbs/associates/footer. Both share
    layouts/partials/public-head.blade.php — the ONE definition of the tenant
    <head> (theme CSS vars, logo ratio, favicon, SEO, Vite). Anything that must
    be true of every tenant-facing page belongs in that partial, not here.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="overflow-x-clip">

@include('layouts.partials.public-head')

<body class="bg-surface text-text antialiased overflow-x-hidden">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded focus:bg-brand-primary focus:px-4 focus:py-2 focus:text-white focus:shadow-lg">
        {{ __('common.skip_to_content') }}
    </a>
    <x-public.navigation />
    <x-public.news-ticker />

    {{-- Breadcrumbs (auto-generated for all pages except home) --}}
    @php
        $currentRoute = Route::currentRouteName() ?? '';

        // Routes where the marketing footer is suppressed on mobile — see the
        // footer block below for the reasoning.
        $hideFooterOnMobile = in_array($currentRoute, ['register.show', 'register.submitted'], true);
    @endphp
    @if($currentRoute && $currentRoute !== 'public.home')
        <x-breadcrumbs />
    @endif

    <main id="main-content" tabindex="-1">
        @hasSection('content')
            @yield('content')
        @elseif(isset($slot))
            {{ $slot }}
        @endif
    </main>

    <x-public.associates-block placement="above_footer" />

    {{-- The big multi-column marketing footer, hidden below lg on the registration
         flow (wizard + its confirmation screen). On a phone those are focused,
         app-like states that already own the bottom edge with the wizard's sticky
         Back/Continue bar; a browsing-oriented footer under them just makes the
         page feel endless and competes with the CTA. Blade renders server-side and
         cannot know the viewport, so this is a CSS visibility class rather than an
         @if — the footer is still served and returns intact from lg up, where
         there is room for it. Everywhere else it renders exactly as before. --}}
    @if ($hideFooterOnMobile)
        <div class="hidden lg:block">
            <x-public.footer />
        </div>
    @else
        <x-public.footer />
    @endif

    <x-back-to-top />

    {{-- App-style 5-tab bottom navigation (mobile only; hidden at lg and up).
         Suppressed on the registration wizard: that flow owns the mobile sticky
         action bar (Back / Continue) pinned to the same bottom edge, and the two
         fixed bars would overlap (the 5-tab bar sits above the wizard's CTA and
         steals its taps). --}}
    @unless (in_array(Route::currentRouteName(), ['register.show'], true))
        <x-public.mobile-bottom-nav />
    @endunless

    {{-- Click-to-enlarge image lightbox (members + gallery + any future public
         page). Included once here so the singleton overlay is available
         site-wide; triggers opt in with [data-lightbox-src]. --}}
    <x-public.image-lightbox />

    @stack('scripts')
</body>

</html>
