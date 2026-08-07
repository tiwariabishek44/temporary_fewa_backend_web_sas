@php
    use App\Support\Theme\Theme;

    $themeColors = Theme::colors();
    $theme = Theme::all();
    $faviconUrl = $theme['theme.logo.favicon_path'] ?? asset('icons/favicon.png');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $orgName }} — FewaOMS</title>
    <link rel="icon" type="image/png" href="{{ $faviconUrl }}">

    <style>
        :root {
            @foreach ($themeColors as $key => $value)
                --color-{{ $key }}: {{ $value }};
            @endforeach
        }
    </style>

    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif
</head>

<body class="bg-surface text-text antialiased">
    <div class="flex min-h-screen items-center justify-center">
        <div class="text-center space-y-6 px-4">
            <img src="{{ $logoUrl }}" alt="{{ $orgName }}" class="mx-auto h-28 w-auto">
            <h1 class="font-display text-3xl font-bold text-text">{{ $orgName }}</h1>
            <p class="text-sm text-text-muted tracking-wide">FewaOMS</p>
        </div>
    </div>
</body>

</html>
