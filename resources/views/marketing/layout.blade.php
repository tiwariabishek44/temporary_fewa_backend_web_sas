@php
    $locale = app()->getLocale();
    $altLocale = $locale === 'ne' ? 'en' : 'ne';
    $altLabel = $altLocale === 'ne' ? 'नेपाली' : 'EN';
    $canonical = url()->current();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? __('marketing.home.hero.title_a').' '.__('marketing.home.hero.title_b') }}</title>
    <meta name="description" content="{{ $description ?? __('marketing.home.hero.subtitle') }}">
    <link rel="canonical" href="{{ $canonical }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $title ?? 'FewaOMS' }}">
    <meta property="og:description" content="{{ $description ?? __('marketing.home.hero.subtitle') }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:locale" content="{{ $locale === 'ne' ? 'ne_NP' : 'en_US' }}">
    <meta name="twitter:card" content="summary">

    <link rel="icon" type="image/png" href="{{ asset('icons/favicon.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=inter:400,500,600,700&display=swap">
    <style>
        *{margin:0;padding:0;box-sizing:border-box}
        body{font-family:'Inter',ui-sans-serif,system-ui,sans-serif;background:#0f172a;color:#e2e8f0;line-height:1.6}
        a{color:#a5b4fc;text-decoration:none}
        a:hover{color:#c7d2fe}
        .container{max-width:1100px;margin:0 auto;padding:0 1.5rem}
        nav{padding:1.25rem 0;border-bottom:1px solid #1e293b}
        nav .container{display:flex;align-items:center;justify-content:space-between}
        .brand{font-size:1.25rem;font-weight:700;color:#fff;background:linear-gradient(135deg,#3b82f6,#8b5cf6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
        .nav-links{display:flex;gap:1.5rem;align-items:center}
        .nav-links a{color:#cbd5e1;font-size:.95rem;font-weight:500}
        .lang-toggle{font-size:.825rem;padding:.4rem .65rem;border:1px solid #334155;border-radius:6px;color:#cbd5e1;}
        .lang-toggle:hover{border-color:#475569;color:#fff;}
        .btn{display:inline-block;padding:.625rem 1.25rem;border-radius:8px;font-weight:600;font-size:.9rem;transition:all .15s;cursor:pointer;border:0}
        .btn-primary{background:#4f46e5;color:#fff}
        .btn-primary:hover{background:#6366f1;color:#fff}
        .btn-secondary{background:#1e293b;color:#e2e8f0;border:1px solid #334155}
        .btn-secondary:hover{border-color:#475569}
        .btn-lg{padding:.875rem 1.75rem;font-size:1rem}
        footer{padding:3rem 0;margin-top:5rem;border-top:1px solid #1e293b;color:#64748b;font-size:.875rem}
        footer .container{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:1rem}
        footer a{color:#94a3b8}
        @media(max-width:640px){.nav-links{gap:.85rem}.nav-links .nav-link-extra{display:none}}
    </style>
    @stack('head')
</head>
<body>
    <nav>
        <div class="container">
            <a href="{{ route('marketing.home') }}" class="brand">FewaOMS</a>
            <div class="nav-links">
                <a class="nav-link-extra" href="{{ route('marketing.pricing') }}">{{ __('marketing.nav.pricing') }}</a>
                <a class="nav-link-extra" href="{{ route('marketing.about') }}">{{ __('marketing.nav.about') }}</a>
                <a class="nav-link-extra" href="{{ route('marketing.contact.show') }}">{{ __('marketing.nav.contact') }}</a>
                <a href="{{ route('marketing.locale.set', ['locale' => $altLocale]) }}" class="lang-toggle">{{ $altLabel }}</a>
                <a href="{{ route('marketing.signup.show') }}" class="btn btn-primary">{{ __('marketing.nav.signup') }}</a>
            </div>
        </div>
    </nav>

    <main>
        @yield('content')
    </main>

    <footer>
        <div class="container">
            <div>{{ __('marketing.footer.copy', ['year' => now()->year]) }}</div>
            <div style="display:flex;gap:1.25rem">
                <a href="{{ route('marketing.pricing') }}">{{ __('marketing.nav.pricing') }}</a>
                <a href="{{ route('marketing.about') }}">{{ __('marketing.nav.about') }}</a>
                <a href="{{ route('marketing.contact.show') }}">{{ __('marketing.nav.contact') }}</a>
                <a href="{{ route('marketing.terms') }}">{{ __('marketing.footer.terms') }}</a>
                <a href="{{ route('marketing.privacy') }}">{{ __('marketing.footer.privacy') }}</a>
            </div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
