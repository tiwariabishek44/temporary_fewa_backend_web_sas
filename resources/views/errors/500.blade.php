@extends('layouts.public')

@section('title', __('Server Error'))

@section('content')
    <div class="min-h-[80vh] flex items-center justify-center px-4 py-16">
        <div class="max-w-2xl mx-auto text-center animate-fade-in-up">
            <!-- Error Code -->
            <div class="mb-8">
                <h1
                    class="text-9xl font-display font-bold text-status-warning opacity-20 select-none animate-pulse">
                    500
                </h1>
            </div>

            <!-- Icon -->
            <div class="mb-8">
                <svg class="w-32 h-32 mx-auto text-status-warning/60" fill="none" stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z">
                    </path>
                </svg>
            </div>

            <!-- Message -->
            <div class="mb-12 space-y-4">
                <h2 class="text-3xl md:text-4xl font-display font-bold text-text">
                    {{ __('Something Went Wrong') }}
                </h2>
                <p class="text-lg text-text-muted max-w-md mx-auto">
                    {{ __('We are experiencing technical difficulties. Our team has been notified and is working on a fix.') }}
                </p>
            </div>

            <!-- Actions -->
            <div class="flex flex-col sm:flex-row gap-4 justify-center items-center">
                <button onclick="window.location.reload()" class="btn-primary">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15">
                        </path>
                    </svg>
                    {{ __('Retry') }}
                </button>

                <a href="{{ url('/') }}" class="btn-outline">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6">
                        </path>
                    </svg>
                    {{ __('Go to Homepage') }}
                </a>
            </div>

            <!-- Status Message -->
            <div class="mt-16 pt-8 border-t border-border">
                <p class="text-sm text-text-muted mb-2">{{ __('Please try again in a few moments.') }}</p>
                <p class="text-sm text-text-muted">
                    {{ __('If the problem persists, contact') }}
                    @php $contactEmail = \App\Support\Settings\Settings::get('org.email', 'info@fewatech.com.np'); @endphp
                    <a href="mailto:{{ $contactEmail }}" class="text-brand-primary hover:underline font-medium">
                        {{ $contactEmail }}
                    </a>
                </p>
            </div>
        </div>
    </div>
@endsection
