@extends('layouts.public')

@section('title', $form->title())

@section('content')
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ $form->title() }}</h1>
        </div>
    </section>

    <section class="relative bg-surface px-4 py-16 sm:px-6 lg:px-8">
        <div class="relative mx-auto max-w-xl text-center">
            <div class="border border-border bg-white p-8">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-primary/10">
                    <svg class="h-7 w-7 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <h2 class="mt-5 text-xl font-semibold text-text">{{ __('This form is not accepting responses') }}</h2>
                <p class="mt-2 text-sm leading-relaxed text-text-muted">
                    {{ __('This form is currently closed. Please check back later or contact the organisation for details.') }}
                </p>
            </div>
        </div>
    </section>
@endsection
