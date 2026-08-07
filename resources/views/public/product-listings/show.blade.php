@extends('layouts.public')

@section('title', $product->name)

@section('content')
<div class="bg-surface py-6">
    <div class="mx-auto max-w-4xl px-4 sm:px-6 lg:px-8">

        {{-- Breadcrumbs --}}
        <nav class="mb-6 flex items-center gap-2 text-sm text-text-muted" aria-label="Breadcrumb">
            <a href="{{ route('public.home') }}" class="hover:text-brand-primary">Home</a>
            <span aria-hidden="true">›</span>
            <a href="{{ route('public.products.index') }}" class="hover:text-brand-primary">Products</a>
            <span aria-hidden="true">›</span>
            <span class="text-text">{{ $product->name }}</span>
        </nav>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">

            {{-- Gallery --}}
            <div>
                @if ($product->images->isNotEmpty())
                    <div class="overflow-hidden rounded-2xl border border-border bg-white">
                        <img
                            id="pl-main-img"
                            src="{{ $product->images->first()->url }}"
                            alt="{{ $product->name }}"
                            class="h-72 w-full object-cover sm:h-96"
                        >
                    </div>

                    @if ($product->images->count() > 1)
                        <div class="mt-3 flex gap-2 overflow-x-auto pb-1" id="pl-thumbs">
                            @foreach ($product->images as $image)
                                <button
                                    type="button"
                                    data-src="{{ $image->url }}"
                                    class="shrink-0 overflow-hidden rounded-xl border-2 border-transparent focus:outline-none focus:ring-2 focus:ring-brand-primary pl-thumb"
                                    aria-label="View image {{ $loop->iteration }}"
                                >
                                    <img
                                        src="{{ $image->url }}"
                                        alt="{{ $product->name }} — image {{ $loop->iteration }}"
                                        class="h-16 w-16 object-cover"
                                        loading="lazy"
                                    >
                                </button>
                            @endforeach
                        </div>
                    @endif
                @else
                    <div class="flex h-72 w-full items-center justify-center rounded-2xl border border-border bg-white text-text-muted sm:h-96">
                        <svg class="h-16 w-16 opacity-20" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3 21h18M21 3H3M6.75 6.75h.008v.008H6.75V6.75z"/>
                        </svg>
                    </div>
                @endif
            </div>

            {{-- Product details --}}
            <div class="flex flex-col gap-4">
                <div>
                    @if ($product->category)
                        <span class="inline-flex items-center rounded-full bg-brand-primary/10 px-3 py-1 text-xs font-semibold uppercase tracking-wide text-brand-primary">
                            {{ $product->category->name_en }}
                        </span>
                    @endif

                    <h1 class="mt-2 break-words text-2xl font-bold leading-tight text-text">{{ $product->name }}</h1>

                    @if ($product->businessListing)
                        <p class="mt-1 text-sm text-text-muted">by {{ $product->businessListing->business_name }}</p>
                    @endif
                </div>

                {{-- Price --}}
                <div class="rounded-xl border border-border bg-white p-4">
                    <p class="text-xl font-bold text-brand-primary">
                        @if ($product->price)
                            NPR {{ number_format($product->price, 2) }}
                            @if ($product->is_negotiable)
                                <span class="ml-1 text-sm font-normal text-text-muted">(Negotiable)</span>
                            @endif
                        @else
                            <span class="text-text-muted text-base font-medium">Price on request</span>
                        @endif
                    </p>

                    <p class="mt-1 text-sm">
                        @if ($product->is_available)
                            <span class="inline-flex items-center gap-1 font-medium text-green-600">
                                <span class="h-2 w-2 rounded-full bg-green-500"></span>
                                Available
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 font-medium text-red-600">
                                <span class="h-2 w-2 rounded-full bg-red-500"></span>
                                Currently unavailable
                            </span>
                        @endif
                    </p>
                </div>

                {{-- Contact actions --}}
                @if ($callHref || $whatsAppHref)
                    <div class="flex flex-wrap gap-3">
                        @if ($callHref)
                            <a
                                href="{{ $callHref }}"
                                class="inline-flex items-center gap-2 rounded-lg bg-brand-primary px-5 py-2.5 text-sm font-semibold text-white transition hover:opacity-90"
                            >
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 002.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 01-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 00-1.091-.852H4.5A2.25 2.25 0 002.25 4.5v2.25z"/>
                                </svg>
                                Call
                            </a>
                        @endif

                        @if ($whatsAppHref)
                            <a
                                href="{{ $whatsAppHref }}"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-2 rounded-lg border border-border bg-white px-5 py-2.5 text-sm font-semibold text-text transition hover:border-green-500 hover:text-green-600"
                            >
                                <svg class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>
                                </svg>
                                WhatsApp
                            </a>
                        @endif
                    </div>
                @endif

                {{-- Description --}}
                @if ($product->description)
                    <div class="rounded-xl border border-border bg-white p-4">
                        <h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-text-muted">Description</h2>
                        <p class="text-sm leading-relaxed text-text">{{ $product->description }}</p>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    var mainImg = document.getElementById('pl-main-img');
    var thumbs = document.querySelectorAll('.pl-thumb');
    if (!mainImg || !thumbs.length) return;

    thumbs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            mainImg.src = btn.dataset.src;
            thumbs.forEach(function (b) { b.classList.remove('border-brand-primary'); b.classList.add('border-transparent'); });
            btn.classList.remove('border-transparent');
            btn.classList.add('border-brand-primary');
        });
    });

    if (thumbs[0]) {
        thumbs[0].classList.remove('border-transparent');
        thumbs[0].classList.add('border-brand-primary');
    }
}());
</script>
@endpush
@endsection
