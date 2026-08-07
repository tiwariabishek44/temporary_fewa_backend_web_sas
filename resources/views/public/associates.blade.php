@extends('layouts.public')

@section('title', __('associates.public.page_title'))

@php
    // Only render groups that actually have at least one active associate.
    $populatedGroups = collect($groups ?? [])->filter(fn ($group) => ! empty($group['items']))->values();
@endphp

@section('content')
    <section class="px-4 py-14 sm:px-6 sm:py-20 lg:px-8">
        <div class="mx-auto max-w-7xl space-y-12">
            {{-- Page header --}}
            <header class="max-w-2xl space-y-3">
                <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ __('associates.public.page_title') }}</h1>
                <p class="text-base text-text-muted">{{ __('associates.public.page_intro') }}</p>
            </header>

            @forelse ($populatedGroups as $group)
                <div class="space-y-6">
                    {{-- Type heading + description --}}
                    <div class="border-b border-border pb-4">
                        <h2 class="font-display text-xl font-bold text-text sm:text-2xl">{{ $group['name'] }}</h2>
                        @if (! empty($group['description']))
                            <p class="mt-1 text-sm text-text-muted">{{ $group['description'] }}</p>
                        @endif
                    </div>

                    {{-- Responsive logo grid --}}
                    <div class="grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                        @foreach ($group['items'] as $associate)
                            @php $alt = $associate['logo_alt'] ?? $associate['name'] ?? $group['name']; @endphp

                            @if (! empty($associate['link_url']))
                                <a href="{{ $associate['link_url'] }}" target="_blank" rel="noopener noreferrer"
                                   @if (! empty($associate['name'])) title="{{ $associate['name'] }}" @endif
                                   class="group flex flex-col items-center gap-3 rounded-xl border border-border bg-white p-5 shadow-sm transition duration-300 hover:-translate-y-1 hover:border-brand-primary hover:shadow-md">
                                    <div class="flex h-16 w-full items-center justify-center overflow-hidden">
                                        <img src="{{ $associate['logo_url'] }}" alt="{{ $alt }}"
                                             class="h-full max-w-full object-contain grayscale opacity-70 transition duration-300 group-hover:grayscale-0 group-hover:opacity-100"
                                             loading="lazy">
                                    </div>
                                    @if (! empty($associate['name']))
                                        <p class="line-clamp-2 text-center text-xs font-medium text-text">{{ $associate['name'] }}</p>
                                    @endif
                                </a>
                            @else
                                <div @if (! empty($associate['name'])) title="{{ $associate['name'] }}" @endif
                                     class="flex flex-col items-center gap-3 rounded-xl border border-border bg-white p-5 shadow-sm">
                                    <div class="flex h-16 w-full items-center justify-center overflow-hidden">
                                        <img src="{{ $associate['logo_url'] }}" alt="{{ $alt }}"
                                             class="h-full max-w-full object-contain"
                                             loading="lazy">
                                    </div>
                                    @if (! empty($associate['name']))
                                        <p class="line-clamp-2 text-center text-xs font-medium text-text">{{ $associate['name'] }}</p>
                                    @endif
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="rounded-xl border border-border bg-surface px-6 py-16 text-center">
                    <p class="text-sm text-text-muted">{{ __('associates.public.empty') }}</p>
                </div>
            @endforelse
        </div>
    </section>
@endsection
