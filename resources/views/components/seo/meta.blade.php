@props(['route' => null, 'model' => null, 'title' => null, 'description' => null, 'image' => null])

@php
    $locale = app()->getLocale();

    // Get SEO data
    if ($model) {
        $seo = \App\Support\Seo\SeoHelper::forModel($model, $locale);
    } elseif ($route) {
        $seo = \App\Support\Seo\SeoHelper::forRoute($route, $locale);
    } else {
        $currentRoute = Route::currentRouteName() ?? 'public.home';
        $seo = \App\Support\Seo\SeoHelper::forRoute($currentRoute, $locale);
    }

    // Override with provided props
    if ($title) {
        $seo['meta_title'] = $title;
        $seo['og_title'] = $title;
        $seo['twitter_title'] = $title;
    }
    if ($description) {
        $seo['meta_description'] = $description;
        $seo['og_description'] = $description;
        $seo['twitter_description'] = $description;
    }
    if ($image) {
        $seo['og_image'] = $image;
        $seo['twitter_image'] = $image;
    }

    // url()->current() resolves to the tenant's canonical host because
    // TenancyServiceProvider calls url()->forceRootUrl() with CanonicalHost.
    $currentUrl = url()->current();

    // Per-tenant org name (Settings org.name_*), NOT the platform app name.
    $siteName = \App\Support\Seo\SeoHelper::siteName($locale);

    // hreflang alternates: same path on the canonical host, per supported
    // locale. The app drives locale via the `lang` query param / cookie, so we
    // emit ?lang=<code> alternates plus an x-default.
    $supportedLocales = \App\Support\Settings\Settings::supportedLocales() ?: ['en', 'ne'];
    $pathOnly = url()->current();
@endphp

{{-- Basic Meta --}}
@if(!empty($seo['meta_description']))
    <meta name="description" content="{{ $seo['meta_description'] }}">
@endif

@if(!empty($seo['meta_keywords']))
    <meta name="keywords" content="{{ $seo['meta_keywords'] }}">
@endif

@if(!empty($seo['canonical_url']))
    <link rel="canonical" href="{{ $seo['canonical_url'] }}">
@endif

{{-- hreflang alternates (en / ne) on the canonical host --}}
@foreach($supportedLocales as $altLocale)
    <link rel="alternate" hreflang="{{ $altLocale === 'ne' ? 'ne' : 'en' }}" href="{{ $pathOnly . (str_contains($pathOnly, '?') ? '&' : '?') . 'lang=' . $altLocale }}">
@endforeach
<link rel="alternate" hreflang="x-default" href="{{ $pathOnly }}">


@if($seo['no_index'] || $seo['no_follow'])
    <meta name="robots" content="{{ $seo['no_index'] ? 'noindex' : 'index' }},{{ $seo['no_follow'] ? 'nofollow' : 'follow' }}">
@endif

{{-- Open Graph / Facebook --}}
<meta property="og:type" content="{{ $seo['og_type'] }}">
<meta property="og:url" content="{{ $currentUrl }}">
<meta property="og:title" content="{{ $seo['og_title'] }}">

@if(!empty($seo['og_description']))
    <meta property="og:description" content="{{ $seo['og_description'] }}">
@endif

@if(!empty($seo['og_image']))
    <meta property="og:image" content="{{ $seo['og_image'] }}">
    <meta property="og:image:secure_url" content="{{ $seo['og_image'] }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="{{ $seo['og_title'] }}">
@endif

<meta property="og:locale" content="{{ $seo['og_locale'] }}">
<meta property="og:site_name" content="{{ $siteName }}">

{{-- Twitter Card --}}
<meta name="twitter:card" content="{{ $seo['twitter_card'] }}">
<meta name="twitter:url" content="{{ $currentUrl }}">
<meta name="twitter:title" content="{{ $seo['twitter_title'] }}">

@if(!empty($seo['twitter_description']))
    <meta name="twitter:description" content="{{ $seo['twitter_description'] }}">
@endif

@if(!empty($seo['twitter_image']))
    <meta name="twitter:image" content="{{ $seo['twitter_image'] }}">
    <meta name="twitter:image:alt" content="{{ $seo['twitter_title'] }}">
@endif

@if(!empty($seo['twitter_site']))
    <meta name="twitter:site" content="{{ $seo['twitter_site'] }}">
@endif

@if(!empty($seo['twitter_creator']))
    <meta name="twitter:creator" content="{{ $seo['twitter_creator'] }}">
@endif

{{-- Additional Meta --}}
<meta name="theme-color" content="#ffffff">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="format-detection" content="telephone=no">
