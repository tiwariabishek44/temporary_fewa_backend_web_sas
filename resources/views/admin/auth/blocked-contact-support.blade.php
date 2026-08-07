<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('Access Restricted') }}</title>
    <link rel="icon" href="{{ asset('icons/favicon.png') }}" type="image/png">
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-dvh bg-surface">

    <div class="flex min-h-dvh items-center justify-center px-4 py-8 sm:px-6">
        <div class="w-full max-w-[440px]">

            <div class="border border-border bg-surface-alt p-8 text-center shadow-sm sm:p-10">

                {{-- Shield icon --}}
                <div class="mx-auto mb-5 flex h-16 w-16 items-center justify-center bg-status-danger/10">
                    <svg class="h-8 w-8 text-status-danger" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0-10.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.75c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285ZM12 15.75h.008v.008H12v-.008Z" />
                    </svg>
                </div>

                {{-- Heading --}}
                <h1 class="font-display text-xl font-bold text-text">{{ __('Access Restricted') }}</h1>

                <p class="mt-3 text-sm leading-relaxed text-text-muted">
                    {{ __('Your IP address has been blocked due to multiple failed login attempts. This is a security measure to protect the system.') }}
                </p>

                {{-- Divider --}}
                <div class="my-6 h-px bg-border"></div>

                {{-- Contact support --}}
                <p class="text-sm font-medium text-text">{{ __('Contact Technical Support') }}</p>
                <p class="mt-2 text-sm text-text-muted">
                    {{ __('Please reach out to your system administrator or technical support team to restore access.') }}
                </p>

                @php
                    $supportEmail = \App\Support\Settings\Settings::get('org.email');
                @endphp
                @if ($supportEmail)
                    <a href="mailto:{{ $supportEmail }}" class="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-brand-primary hover:underline">
                        <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75" />
                        </svg>
                        {{ $supportEmail }}
                    </a>
                @endif
            </div>
        </div>
    </div>
</body>
</html>
