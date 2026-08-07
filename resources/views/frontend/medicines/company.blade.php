@extends('layouts.public')

@section('title', $company->name)

@section('content')
<div class="mx-auto max-w-4xl px-4 py-10 space-y-6">
    {{-- Breadcrumb --}}
    <nav class="text-sm text-text-muted flex items-center gap-1.5 flex-wrap">
        <a href="{{ route('frontend.medicines.index') }}" class="hover:text-brand-primary">{{ __('medicines.title') }}</a>
        <span>/</span>
        <span class="text-text">{{ $company->name }}</span>
    </nav>

    {{-- Header --}}
    <div>
        <h1 class="text-2xl font-semibold text-text">{{ $company->name }}</h1>
        @if ($company->country)
            <p class="mt-1 text-sm text-text-muted">{{ $company->country }}</p>
        @endif
    </div>

    {{-- Medicines list.
         $showBrands is the §7.3 `brands` flag; $medicines is NULL (not an empty
         paginator) when it denies the viewer, because the controller never ran the
         query. `companies` and `brands` are separate flags on purpose: a tenant may
         publish company pages while withholding the brand catalog, and this is what
         that combination looks like. --}}
    @if (! $showBrands)
        <p class="text-text-muted py-6" data-brands-withheld>{{ __('medicines.public.brands_not_public') }}</p>
    @elseif ($medicines->isEmpty())
        <p class="text-text-muted py-6">{{ __('medicines.public.no_company_medicines') }}</p>
    @else
        <div class="space-y-3">
            <h2 class="text-base font-semibold text-text">
                {{ __('medicines.title') }}
                <span class="ml-1.5 text-sm font-normal text-text-muted">({{ $medicines->total() }})</span>
            </h2>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($medicines as $med)
                    <a
                        href="{{ route('frontend.medicines.show', $med->slug) }}"
                        class="block rounded-xl border border-border bg-white p-4 transition hover:border-brand-primary/30 hover:shadow-sm"
                    >
                        <h3 class="text-sm font-semibold leading-tight text-text">{{ $med->name }}</h3>
                        @if ($med->strength)
                            <p class="mt-0.5 text-xs text-text-muted">{{ $med->strength }}</p>
                        @endif
                        @php
                            $mrp = $med->mrpPrice();
                        @endphp
                        @if ($mrp || $med->generic)
                            <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                                @if ($mrp)
                                    <span class="rounded-full bg-surface px-2.5 py-0.5 text-xs text-text-muted">
                                        @if ($mrp->price_npr !== null){{ __('Rs') }} {{ number_format((float) $mrp->price_npr, 2) }}@endif
                                        @if ($mrp->unit) / {{ $mrp->unit->name }}@endif
                                    </span>
                                @endif
                                @if ($med->generic)
                                    <a
                                        href="{{ route('frontend.medicines.generic', $med->generic->slug) }}"
                                        class="rounded-full bg-brand-primary/10 px-2.5 py-0.5 text-xs text-brand-primary hover:bg-brand-primary/20"
                                        onclick="event.stopPropagation()"
                                    >{{ $med->generic->name }}</a>
                                @endif
                            </div>
                        @endif
                    </a>
                @endforeach
            </div>

            <div class="mt-6">
                {{ $medicines->links() }}
            </div>
        </div>
    @endif
</div>
@endsection
