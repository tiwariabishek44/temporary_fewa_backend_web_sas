@extends('layouts.public')

@section('title', __('removal.account.title'))

@section('content')
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('removal.account.title') }}</h1>
        </div>
    </section>

    {{-- Intro + Form --}}
    <section class="relative bg-surface px-4 py-16 sm:px-6 lg:px-8">
        <div class="relative mx-auto max-w-2xl">
            <p class="text-base leading-relaxed text-text-muted">{{ __('removal.account.intro') }}</p>

            <div class="card-featured mt-8 p-8">
                @if (session('status'))
                    <div class="mb-6 rounded-lg border border-brand-secondary/20 bg-brand-secondary/10 px-4 py-3 text-sm text-brand-secondary">
                        {{ session('status') }}
                    </div>
                @endif

                <form action="{{ route('public.account-deletion.submit') }}" method="POST" class="space-y-5">
                    @csrf
                    @include('public.partials.removal-fields')

                    <button type="submit" class="hero-gradient inline-flex w-full items-center justify-center gap-2 rounded-xl px-6 py-4 font-bold text-white shadow-lg shadow-brand-primary/20 transition-all hover:-translate-y-0.5 hover:shadow-xl">
                        {{ __('removal.form.submit') }}
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6"/>
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </section>
@endsection
