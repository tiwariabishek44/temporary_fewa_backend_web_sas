@extends('layouts.public')

@section('title', __('availability.public_title'))

@php
    $locale = app()->getLocale();
@endphp

@section('content')

{{-- Page header --}}
<section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-6xl">
        <h1 class="font-display text-3xl font-bold tracking-tight text-text sm:text-4xl">{{ __('availability.public_networks_title') }}</h1>
    </div>
</section>

{{-- Network cards --}}
<section class="bg-surface px-4 py-8 sm:px-6 sm:py-10 lg:px-8 lg:py-14">
    <div class="mx-auto max-w-6xl">
        @if ($networks->isEmpty())
            <div class="rounded-2xl border border-dashed border-border bg-white p-12 text-center sm:p-16">
                <h2 class="mt-2 text-xl font-bold text-text">{{ __('availability.public_empty') }}</h2>
            </div>
        @else
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($networks as $network)
                    @php
                        $title = $network->title($locale);
                        $description = $locale === 'ne' ? ($network->description_ne ?: $network->description_en) : $network->description_en;
                    @endphp
                    <a href="{{ route('public.availability.show', $network->slug) }}"
                       class="flex flex-col overflow-hidden rounded-2xl border border-border bg-white shadow-sm transition-shadow duration-150 hover:shadow-md">
                        <div class="flex flex-1 flex-col gap-2 px-5 py-5">
                            <h3 class="text-base font-semibold text-text">{{ $title }}</h3>
                            @if ($description)
                                <p class="text-sm leading-relaxed text-text-muted break-words">{{ $description }}</p>
                            @endif
                            <span class="mt-auto inline-flex items-center gap-1.5 pt-2 text-sm font-semibold text-brand-primary">
                                {{ __('availability.public_view_map') }}
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M17.25 8.25L21 12m0 0l-3.75 3.75M21 12H3"/>
                                </svg>
                            </span>
                        </div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>

@endsection
