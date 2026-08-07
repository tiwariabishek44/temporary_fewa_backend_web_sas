@extends('layouts.public')

@section('title', __('legal.public.index.title'))

@php
    $isNepali = app()->getLocale() === 'ne';
@endphp

@section('content')
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-4xl">
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('legal.public.index.heading') }}</h1>
            <p class="mt-2 text-base text-text-muted">{{ __('legal.public.index.subheading') }}</p>
        </div>
    </section>

    {{-- Categories & Documents --}}
    <section class="relative bg-surface px-4 pb-16 pt-10 sm:px-6 sm:pb-20 sm:pt-12 lg:px-8 lg:pb-24">
        <div class="absolute left-0 bottom-0 h-96 w-96 -translate-x-1/2 translate-y-1/2 rounded-full bg-brand-accent/5 blur-3xl"></div>

        <div class="relative mx-auto max-w-4xl">
            @forelse ($categories as $category)
                <div class="@if (!$loop->first) mt-12 @endif">
                    <h2 class="font-display text-2xl font-bold text-text">
                        {{ $isNepali ? $category->name_ne : $category->name_en }}
                    </h2>

                    <ul class="mt-5 space-y-3">
                        @foreach ($category->documents as $document)
                            <li>
                                <a href="{{ route('public.legal.show', $document->slug) }}"
                                   class="group flex items-center justify-between gap-3 rounded-2xl border border-border bg-white px-5 py-4 shadow-lg shadow-slate-900/5 transition hover:-translate-y-0.5 hover:border-brand-primary hover:shadow-xl">
                                    <span class="flex items-center gap-3">
                                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-brand-primary/10 text-brand-primary">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" class="h-5 w-5">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                            </svg>
                                        </span>
                                        <span class="font-semibold text-text transition-colors group-hover:text-brand-primary">
                                            {{ $isNepali ? $document->title_ne : $document->title_en }}
                                        </span>
                                    </span>
                                    <svg class="h-5 w-5 shrink-0 text-brand-primary transition-transform duration-300 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                    </svg>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <div class="card mx-auto w-full max-w-md rounded-[2rem] border-2 border-dashed p-10 text-center">
                    <svg class="mx-auto h-20 w-20 text-text-muted/50" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <h2 class="mt-6 font-display text-2xl font-bold text-text">{{ __('legal.public.index.empty_title') }}</h2>
                    <p class="mt-3 text-base text-text-muted">{{ __('legal.public.index.empty_body') }}</p>
                </div>
            @endforelse
        </div>
    </section>
@endsection
