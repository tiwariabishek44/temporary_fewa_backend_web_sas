@extends('layouts.public')

@php
    $locale = app()->getLocale();
    $title = $network->title($locale);
    $description = $locale === 'ne' ? ($network->description_ne ?: $network->description_en) : $network->description_en;

    // Optional 3:2 cover banner (admin-uploaded). Resolve the same way the admin
    // preview does — File row → public disk URL — guarded for a missing row.
    $bannerFile = $network->banner_file_id ? \App\Models\File::find($network->banner_file_id) : null;
    $bannerUrl = $bannerFile ? \Illuminate\Support\Facades\Storage::disk($bannerFile->disk)->url($bannerFile->path) : null;
@endphp

@section('title', $title)

@section('content')

{{-- Hero header --}}
<section class="relative overflow-hidden bg-gradient-to-br from-brand-primary to-brand-secondary">
    <div class="pointer-events-none absolute -right-20 -top-24 h-64 w-64 rounded-full bg-white/10 blur-3xl"></div>
    <div class="pointer-events-none absolute -bottom-24 -left-16 h-64 w-64 rounded-full bg-black/10 blur-3xl"></div>
    <div class="relative mx-auto max-w-6xl px-4 py-12 text-center sm:px-6 sm:py-16 lg:px-8">
        @if ($bannerUrl)
            <img src="{{ $bannerUrl }}" alt="{{ $title }}"
                 class="mx-auto mb-6 w-full max-w-2xl rounded-2xl object-cover shadow-lg"
                 style="aspect-ratio: 3 / 2;">
        @endif
        <h1 class="font-display text-3xl font-bold tracking-tight text-white sm:text-4xl lg:text-5xl">{{ $title }}</h1>
        @if ($description)
            <p class="mx-auto mt-3 max-w-2xl text-sm text-white sm:text-base">{{ $description }}</p>
        @endif
    </div>
</section>

{{-- Map --}}
<section class="bg-surface px-4 py-8 sm:px-6 sm:py-10 lg:px-8 lg:py-10">
    <div class="mx-auto max-w-5xl">
        <div class="rounded-2xl border border-border bg-white p-4 shadow-sm sm:p-6"
             data-availability-map
             data-drill-base="{{ url('/availability/'.$network->slug.'/districts').'/' }}">
            @include('public.availability._district-map', ['paths' => $paths, 'counts' => $counts])
        </div>
    </div>
</section>

{{-- District-wise list --}}
<section class="bg-surface px-4 pb-10 sm:px-6 sm:pb-14 lg:px-8 lg:pb-16">
    <div class="mx-auto max-w-5xl">
        <h2 class="mb-4 text-xl font-bold text-text">{{ __('availability.public_district') }}</h2>

        @if (empty($summary))
            <div class="rounded-2xl border border-dashed border-border bg-white p-10 text-center">
                <p class="text-sm text-text-muted">{{ __('availability.public_no_providers') }}</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                @foreach ($summary as $d)
                    @php
                        $districtName = $locale === 'ne' ? ($d['name_ne'] ?: $d['name_en']) : $d['name_en'];
                    @endphp
                    <div class="rounded-xl border border-border bg-white px-4 py-3 shadow-sm">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-semibold text-text">{{ $districtName }}</span>
                            <span class="text-xs font-medium text-text-muted">
                                {{ $d['available_count'] }} {{ __('availability.public_available') }}
                                &middot;
                                {{ $d['total_count'] }} {{ __('availability.public_providers') }}
                            </span>
                        </div>
                        <div data-district-panel="{{ $d['code'] }}"></div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>

{{-- JSON blob consumed by the Task-4 map/drill-down JS. --}}
<script type="application/json" id="availability-data">@json(['networkSlug' => $network->slug, 'counts' => $counts])</script>

{{-- Bilingual labels for the drill-down JS (availability-public.js reads
     window.availabilityI18n?.available/.unavailable/.loading/.empty) so the
     district panel renders in the active locale instead of hardcoded English. --}}
@php($availabilityI18n = ['available' => __('availability.available_yes'), 'unavailable' => __('availability.available_no'), 'loading' => __('availability.public_loading'), 'empty' => __('availability.public_no_providers')])
<script>window.availabilityI18n = @json($availabilityI18n);</script>

@endsection
