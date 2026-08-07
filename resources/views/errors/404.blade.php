@extends('layouts.public')

@section('title', __('Page Not Found'))

@section('content')
    <div class="min-h-[80vh] flex items-center justify-center px-4 py-16">
        <div class="max-w-2xl mx-auto text-center animate-fade-in-up">
            <!-- Error Code -->
            <div class="mb-8">
                <h1
                    class="text-9xl font-display font-bold text-brand-primary opacity-20 select-none animate-pulse">
                    404
                </h1>
            </div>

            <!-- Icon -->
            <div class="mb-8">
                <svg class="w-32 h-32 mx-auto text-brand-primary/60" fill="none" stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z">
                    </path>
                </svg>
            </div>

            <!-- Message -->
            <div class="mb-12 space-y-4">
                <h2 class="text-3xl md:text-4xl font-display font-bold text-text">
                    {{ __('Page Not Found') }}
                </h2>
                <p class="text-lg text-text-muted max-w-md mx-auto">
                    {{ __('The page you are looking for might have been removed, had its name changed, or is temporarily unavailable.') }}
                </p>
            </div>

            <!-- Actions -->
            <div class="flex flex-col sm:flex-row gap-4 justify-center items-center">
                <a href="{{ url('/') }}" class="btn-primary">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6">
                        </path>
                    </svg>
                    {{ __('Go to Homepage') }}
                </a>

                <button onclick="window.history.back()" class="btn-outline">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                    </svg>
                    {{ __('Go Back') }}
                </button>
            </div>

            <!-- Additional Help -->
            <div class="mt-16 pt-8 border-t border-border">
                <p class="text-sm text-text-muted mb-4">{{ __('Need help? Contact us at:') }}</p>
                @php $contactEmail = \App\Support\Settings\Settings::get('org.email', 'info@fewatech.com.np'); @endphp
                <a href="mailto:{{ $contactEmail }}" class="text-brand-primary hover:underline font-medium">
                    {{ $contactEmail }}
                </a>
            </div>
        </div>
    </div>
@endsection
