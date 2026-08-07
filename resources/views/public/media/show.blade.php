@extends('layouts.public')

@section('title', $album['title'])

@php
    $isNepali = app()->getLocale() === 'ne';
@endphp

@section('content')
    <section class="bg-surface px-6 py-12">
        <div class="mx-auto flex max-w-5xl flex-col gap-4">
            <a href="{{ route('public.media') }}" class="flex items-center gap-2 text-sm text-brand-primary hover:underline">
                <x-icon name="ph-arrow-left" class="h-4 w-4" />
                <span>{{ $isNepali ? __('media.public.detail.back_ne') : __('media.public.detail.back') }}</span>
            </a>
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <h1 class="font-display text-4xl font-semibold text-text">{{ $album['title'] }}</h1>
                    @if (!empty($album['description']))
                        <p class="mt-4 max-w-2xl text-sm text-text-muted">{{ $album['description'] }}</p>
                    @endif
                </div>
                <div class="text-sm text-text-muted">
                    @if (!empty($album['published_at']))
                        <span>{{ __('media.public.detail.published_on', ['date' => \Illuminate\Support\Carbon::parse($album['published_at'])->translatedFormat('M j, Y')]) }}</span>
                    @endif
                    @if ($album['is_featured'])
                        <span class="ml-3 inline-flex items-center rounded-full bg-brand-primary/10 px-3 py-1 text-xs font-semibold text-brand-primary">
                            {{ __('media.public.labels.featured') }}
                        </span>
                    @endif
                </div>
            </div>
        </div>
    </section>

    <section class="bg-surface-alt px-6 py-16">
        <div class="mx-auto max-w-6xl">
            @if (count($album['items']) > 0)
                <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($album['items'] as $item)
                        <figure class="group overflow-hidden rounded-3xl border border-border bg-white shadow-sm transition hover:-translate-y-1 hover:shadow-lg">
                            @if (!empty($item['image_url']))
                                <img src="{{ $item['image_url'] }}" alt="{{ $item['title'] ?? $album['title'] }}"
                                    data-lightbox-src="{{ $item['image_url'] }}" data-lightbox-alt="{{ $item['title'] ?? $album['title'] }}"
                                    role="button" tabindex="0" aria-label="{{ __('common.view_image') }}"
                                    class="h-72 w-full cursor-zoom-in object-cover transition duration-500 group-hover:scale-105" loading="lazy">
                            @else
                                <div class="flex h-72 w-full items-center justify-center bg-surface-2 text-3xl font-semibold text-text-muted">
                                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($item['title'] ?? $album['title'], 0, 1)) }}
                                </div>
                            @endif
                            <figcaption class="p-5">
                                @if (!empty($item['title']))
                                    <p class="font-display text-lg font-semibold text-text">{{ $item['title'] }}</p>
                                @endif
                                @if (!empty($item['caption']))
                                    <p class="mt-2 text-sm text-text-muted">{{ $item['caption'] }}</p>
                                @endif
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            @else
                <div class="rounded-3xl border border-dashed border-border bg-white p-12 text-center">
                    <h2 class="font-display text-2xl font-semibold text-text">
                        {{ $isNepali ? __('media.public.detail.empty_ne') : __('media.public.detail.empty') }}
                    </h2>
                    <p class="mt-3 text-sm text-text-muted">
                        {{ $isNepali ? __('media.public.detail.empty_copy_ne') : __('media.public.detail.empty_copy') }}
                    </p>
                </div>
            @endif
        </div>
    </section>
@endsection
