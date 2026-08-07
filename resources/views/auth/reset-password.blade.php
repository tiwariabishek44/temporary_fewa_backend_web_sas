@extends('layouts.public')

@section('title', __('auth.reset.title'))

@section('content')
    <section class="px-6 py-16">
        <div class="mx-auto flex min-h-[50vh] w-full max-w-5xl items-center justify-center">
            <div class="w-full max-w-md rounded-2xl border border-border bg-surface-alt p-8 shadow-lg shadow-brand-primary/10">
                <h1 class="font-display text-2xl font-semibold">{{ __('auth.reset.heading') }}</h1>
                <p class="mt-1 text-sm text-text-muted">{{ __('auth.reset.description') }}</p>

                @if (session('status'))
                    <div class="mt-6 rounded-lg border border-brand-primary bg-brand-primary/10 px-4 py-3 text-sm text-brand-primary">
                        {{ session('status') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('password.reset.store') }}" class="mt-8 space-y-6">
                    @csrf
                    <div class="space-y-2">
                        <label for="email" class="text-sm font-medium text-text">{{ __('auth.reset.email_label') }}</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email', request('email')) }}"
                            required
                            class="w-full rounded-lg border border-border bg-surface px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                        @error('email')
                            <p class="text-sm text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label for="code" class="text-sm font-medium text-text">{{ __('auth.reset.code_label') }}</label>
                        <input
                            id="code"
                            type="text"
                            name="code"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            value="{{ old('code') }}"
                            required
                            class="w-full rounded-lg border border-border bg-surface px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                        @error('code')
                            <p class="text-sm text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label for="password" class="text-sm font-medium text-text">{{ __('auth.reset.password_label') }}</label>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            required
                            class="w-full rounded-lg border border-border bg-surface px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                        @error('password')
                            <p class="text-sm text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="space-y-2">
                        <label for="password_confirmation" class="text-sm font-medium text-text">{{ __('auth.reset.password_confirm_label') }}</label>
                        <input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            required
                            class="w-full rounded-lg border border-border bg-surface px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                    </div>

                    <button type="submit" class="btn-primary w-full justify-center">
                        {{ __('auth.reset.submit') }}
                    </button>
                </form>

                <div class="mt-6 text-center text-sm">
                    <a href="{{ route('password.request') }}" class="font-medium text-brand-primary hover:underline">
                        {{ __('auth.reset.back_to_request') }}
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection
