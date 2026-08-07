@extends('layouts.public')

@section('title', __('auth.forgot.title'))

@section('content')
    <section class="px-6 py-16">
        <div class="mx-auto flex min-h-[50vh] w-full max-w-5xl items-center justify-center">
            <div class="w-full max-w-md rounded-2xl border border-border bg-surface-alt p-8 shadow-lg shadow-brand-primary/10">
                <h1 class="font-display text-2xl font-semibold">{{ __('auth.forgot.heading') }}</h1>
                <p class="mt-1 text-sm text-text-muted">{{ __('auth.forgot.description') }}</p>

                @if (session('status'))
                    <div class="mt-6 rounded-lg border border-brand-primary bg-brand-primary/10 px-4 py-3 text-sm text-brand-primary">
                        {{ session('status') }}
                    </div>
                @endif

                <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-6">
                    @csrf
                    <div class="space-y-2">
                        <label for="email" class="text-sm font-medium text-text">{{ __('auth.forgot.email_label') }}</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            required
                            autofocus
                            class="w-full rounded-lg border border-border bg-surface px-4 py-3 text-base focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                        >
                        @error('email')
                            <p class="text-sm text-status-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <button type="submit" class="btn-primary w-full justify-center">
                        {{ __('auth.forgot.submit') }}
                    </button>
                </form>

                <div class="mt-6 text-center text-sm">
                    <a href="{{ route('login') }}" class="font-medium text-brand-primary hover:underline">
                        {{ __('auth.forgot.back_to_login') }}
                    </a>
                </div>
            </div>
        </div>
    </section>
@endsection
