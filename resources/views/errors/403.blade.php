@extends('layouts.public')

@section('title', __('Access Denied'))

@section('content')
    <div class="min-h-[80vh] flex items-center justify-center px-4 py-16">
        <div class="max-w-2xl mx-auto text-center animate-fade-in-up">
            <!-- Error Code -->
            <div class="mb-8">
                <h1
                    class="text-9xl font-display font-bold text-status-danger opacity-20 select-none animate-pulse">
                    403
                </h1>
            </div>

            <!-- Icon -->
            <div class="mb-8">
                <svg class="w-32 h-32 mx-auto text-status-danger/60" fill="none" stroke="currentColor"
                    viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                        d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z">
                    </path>
                </svg>
            </div>

            <!-- Message -->
            <div class="mb-12 space-y-4">
                <h2 class="text-3xl md:text-4xl font-display font-bold text-text">
                    {{ $title ?? __('errors.403.title') }}
                </h2>
                <p class="text-lg text-text-muted max-w-md mx-auto">
                    {{ $message ?? __('errors.403.description') }}
                </p>

                @if (isset($requestId))
                    <p class="text-xs text-text-muted font-mono mt-4">
                        {{ __('Request ID') }}: {{ $requestId }}
                    </p>
                @endif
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

                @auth
                    <a href="{{ route('dashboard') }}" class="btn-outline">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2">
                            </path>
                        </svg>
                        {{ __('Go to Dashboard') }}
                    </a>
                @else
                    <button onclick="window.history.back()" class="btn-outline">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M10 19l-7-7m0 0l7-7m-7 7h18"></path>
                        </svg>
                        {{ __('Go Back') }}
                    </button>
                @endauth
            </div>

            <!-- Additional Help -->
            <div class="mt-16 pt-8 border-t border-border">
                <p class="text-sm text-text-muted">
                    {{ __('If you believe this is an error, please contact support.') }}
                </p>
            </div>
        </div>
    </div>
@endsection
