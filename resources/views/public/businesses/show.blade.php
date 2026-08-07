@extends('layouts.public')

@section('title', $listing->business_name)

@php
    use App\Models\BusinessListingFieldDefinition;
    use Illuminate\Support\Facades\Storage;

    $locale = app()->getLocale();
    $localeKey = $locale === 'ne' ? 'name_ne' : 'name_en';

    $detailFields = $listing->fieldValues
        ->filter(fn ($fv) => $fv->definition !== null
            && $fv->definition->is_public
            && ! in_array($fv->id, $consumedFieldValueIds, true));
@endphp

@push('head')
<script type="application/ld+json">{!! json_encode($jsonLd, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

@section('content')
<div class="bg-surface py-6">
    <x-public.profile-header
        :cover="$coverUrl"
        :avatar="$avatarUrl"
        avatar-shape="rounded"
        :name="$listing->business_name"
        :breadcrumbs="[
            ['label' => __('business_directory.public.breadcrumb_home'), 'url' => route('public.home')],
            ['label' => __('business_directory.public.breadcrumb_directory'), 'url' => route('public.business-directory.index')],
            ['label' => $listing->business_name],
        ]">
        <x-slot:subtitle>
            @if ($category)
                <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-brand-primary">{{ $category }}</span>
            @endif
        </x-slot:subtitle>
        <x-slot:meta>
            @if ($location)
                <span class="inline-flex items-center gap-1">{{ $location }}</span>
            @endif
            @if ($listing->phone_primary)
                <span class="inline-flex items-center gap-1">{{ $listing->phone_primary }}</span>
            @endif
        </x-slot:meta>
        <x-slot:actions>
            @if ($listing->phone_primary)
                <a href="tel:{{ $listing->phone_primary }}"
                   class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-4 py-2 text-sm font-semibold text-white transition hover:opacity-90">
                    {{ __('business_directory.public.call') }}
                </a>
            @endif
            @if ($listing->gps_lat && $listing->gps_lng)
                <a href="https://www.google.com/maps/search/?api=1&query={{ $listing->gps_lat }},{{ $listing->gps_lng }}"
                   target="_blank" rel="noopener"
                   class="inline-flex items-center gap-2 rounded-lg border border-border bg-white px-4 py-2 text-sm font-semibold text-text transition hover:border-brand-primary hover:text-brand-primary">
                    {{ __('business_directory.public.get_directions') }}
                </a>
            @endif
        </x-slot:actions>
    </x-public.profile-header>

    <div class="mx-auto mt-6 max-w-4xl space-y-6 px-4">
        <section class="card border border-border p-6">
            <h2 class="text-lg font-bold text-text">{{ __('business_directory.public.about') }}</h2>
            <dl class="mt-4 grid grid-cols-1 gap-4 text-sm sm:grid-cols-2">
                @if ($listing->phone_primary)
                    <div><dt class="text-text-muted">{{ __('business_directory.public.phone') }}</dt><dd class="text-text">{{ $listing->phone_primary }}</dd></div>
                @endif
                @if ($category)
                    <div><dt class="text-text-muted">{{ __('business_directory.public.category') }}</dt><dd class="text-text">{{ $category }}</dd></div>
                @endif
                @if ($location)
                    <div class="sm:col-span-2"><dt class="text-text-muted">{{ __('business_directory.public.location') }}</dt><dd class="text-text">{{ $location }}</dd></div>
                @endif
            </dl>
        </section>

        @if ($detailFields->isNotEmpty())
            <section class="card border border-border p-6">
                <h2 class="text-lg font-bold text-text">{{ __('business_directory.public.details') }}</h2>
                <dl class="mt-4 grid grid-cols-1 gap-5 sm:grid-cols-2">
                    @foreach ($detailFields as $fieldValue)
                        @php
                            $definition = $fieldValue->definition;
                            $label = $locale === 'ne' && $definition->label_ne ? $definition->label_ne : $definition->label_en;
                            $value = match ($definition->type) {
                                BusinessListingFieldDefinition::TYPE_NUMBER => $fieldValue->value_number !== null ? (float) $fieldValue->value_number : null,
                                BusinessListingFieldDefinition::TYPE_IMAGE => $fieldValue->value_image_path
                                    ? Storage::disk('public')->url($fieldValue->value_image_path) : null,
                                default => $fieldValue->value_text,
                            };
                        @endphp
                        @if (filled($value))
                            <div>
                                <dt class="text-sm text-text-muted">{{ $label }}</dt>
                                <dd class="mt-1 text-sm text-text">
                                    @if ($definition->type === BusinessListingFieldDefinition::TYPE_IMAGE)
                                        <img src="{{ $value }}" alt="{{ $label }}"
                                             class="aspect-video w-full max-w-xs rounded-lg border border-border object-cover">
                                    @else
                                        {{ $value }}
                                    @endif
                                </dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
            </section>
        @endif

        @if ($products->isNotEmpty())
            <section class="card border border-border p-6">
                <h2 class="text-lg font-bold text-text">{{ __('product_listings.public.heading', [], $locale) ?? 'Products' }}</h2>
                <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 md:grid-cols-4">
                    @foreach ($products as $product)
                        <a href="{{ route('public.products.show', $product) }}"
                           class="group flex flex-col border border-border bg-surface transition hover:border-brand-primary">
                            <div class="aspect-square w-full overflow-hidden bg-surface">
                                @if ($product->primaryImage?->url)
                                    <img src="{{ $product->primaryImage->url }}"
                                         alt="{{ $product->name }}"
                                         class="h-full w-full object-cover transition group-hover:scale-105">
                                @else
                                    <div class="flex h-full w-full items-center justify-center bg-surface">
                                        <svg class="h-10 w-10 text-text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M20.25 7.5l-.625 10.632a2.25 2.25 0 01-2.247 2.118H6.622a2.25 2.25 0 01-2.247-2.118L3.75 7.5M10 11.25h4M3.375 7.5h17.25c.621 0 1.125-.504 1.125-1.125v-1.5c0-.621-.504-1.125-1.125-1.125H3.375c-.621 0-1.125.504-1.125 1.125v1.5c0 .621.504 1.125 1.125 1.125z" />
                                        </svg>
                                    </div>
                                @endif
                            </div>
                            <div class="flex flex-1 flex-col p-3">
                                <p class="line-clamp-2 text-sm font-medium text-text">{{ $product->name }}</p>
                                <p class="mt-1 text-sm text-brand-primary">
                                    @if ($product->price !== null)
                                        रू {{ number_format((float) $product->price, 2) }}
                                    @else
                                        <span class="text-text-muted">—</span>
                                    @endif
                                </p>
                            </div>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</div>
@endsection
