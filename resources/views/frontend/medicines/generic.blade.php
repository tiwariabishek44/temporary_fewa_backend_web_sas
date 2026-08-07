@extends('layouts.public')

@section('title', $generic->name)

@section('content')
<div class="mx-auto max-w-4xl px-4 py-10 space-y-6">
    {{-- Breadcrumb --}}
    <nav class="text-sm text-text-muted flex items-center gap-1.5 flex-wrap">
        <a href="{{ route('frontend.medicines.index') }}" class="hover:text-brand-primary">{{ __('medicines.title') }}</a>
        <span>/</span>
        <span class="text-text">{{ $generic->name }}</span>
    </nav>

    {{-- Header --}}
    <div>
        <h1 class="text-2xl font-semibold text-text">{{ $generic->name }}</h1>
        {{-- A generic can sit in several therapeutic classes (DIMS gives 291 of
             them 2-5), so list them all; the systemic shown is the primary's. --}}
        @if ($generic->therapeutics->isNotEmpty())
            @php
                $primaryTherapeutic = $generic->therapeutics->firstWhere('pivot.is_primary', true) ?? $generic->therapeutics->first();
            @endphp
            <p class="mt-1 text-sm text-text-muted">
                {{ $generic->therapeutics->pluck('name')->join(', ') }}
                @if ($primaryTherapeutic->systemic)
                    <span class="mx-1">·</span>{{ $primaryTherapeutic->systemic->name }}
                @endif
            </p>
        @endif
        @if ($generic->pregnancyCategory)
            <p class="mt-1 text-xs text-text-muted">
                {{ __('medicines.pregnancy_category') }}: <span class="font-semibold text-text">{{ $generic->pregnancyCategory->code }}</span>
            </p>
        @endif
    </div>

    @if ($generic->description)
        <div class="rounded-xl border border-border bg-white p-5">
            <p class="text-sm text-text leading-relaxed">{{ $generic->description }}</p>
        </div>
    @endif

    {{-- Clinical info --}}
    @php
        $clinicalFields = [
            'adult_dose'     => __('Adult dose'),
            'child_dose'     => __('Child dose'),
            'renal_dose'     => __('Renal dose'),
            'administration' => __('Administration'),
            'mode_of_action' => __('Mode of action'),
            'side_effects'   => __('Side effects'),
            'precautions'    => __('Precautions'),
        ];
        $hasClinical = collect($clinicalFields)->keys()->some(fn ($f) => filled($generic->$f));
    @endphp

    @if ($hasClinical)
        <div class="rounded-xl border border-border bg-white divide-y divide-border">
            <div class="px-5 py-3">
                <h2 class="text-sm font-semibold text-text">{{ __('Clinical information') }}</h2>
            </div>
            @foreach ($clinicalFields as $field => $label)
                @if ($generic->$field)
                    <div class="px-5 py-3 flex gap-4 text-sm">
                        <span class="w-36 flex-shrink-0 font-medium text-text-muted">{{ $label }}</span>
                        <span class="text-text">{{ $generic->$field }}</span>
                    </div>
                @endif
            @endforeach
        </div>
    @endif

    {{-- Indications --}}
    @php
        $indications = $generic->indications->where('pivot.type', \App\Models\Generic::TYPE_INDICATION);
        $contraIndications = $generic->indications->where('pivot.type', \App\Models\Generic::TYPE_CONTRA_INDICATION);
    @endphp

    <div class="grid gap-4 sm:grid-cols-2">
        @if ($indications->isNotEmpty())
            <div class="rounded-xl border border-border bg-white p-5 space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('Indicated for') }}</h2>
                <ul class="space-y-1">
                    @foreach ($indications as $ind)
                        <li class="flex items-center gap-2 text-sm text-text">
                            <span class="h-1.5 w-1.5 rounded-full bg-status-success flex-shrink-0"></span>
                            {{ $ind->name }}
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($contraIndications->isNotEmpty())
            <div class="rounded-xl border border-border bg-white p-5 space-y-3">
                <h2 class="text-sm font-semibold text-text">{{ __('Contra-indicated in') }}</h2>
                <ul class="space-y-1">
                    @foreach ($contraIndications as $ind)
                        <li class="flex items-center gap-2 text-sm text-text">
                            <span class="h-1.5 w-1.5 rounded-full bg-status-error flex-shrink-0"></span>
                            {{ $ind->name }}
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    {{-- Brands under this generic.
         $showBrands is the §7.3 `brands` flag. It is a DATA gate, not this @if:
         when it denies the viewer the controller never eager-loads `medicines`,
         so the relation is empty here because the rows were never fetched. The
         guard below is what keeps this view from lazy-loading them back in
         (which would silently defeat the gate and re-add an N+1). --}}
    @if ($showBrands && $generic->medicines->isNotEmpty())
        <div class="space-y-3" data-generic-brands>
            <h2 class="text-base font-semibold text-text">{{ __('medicines.public.available_as') }}</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach ($generic->medicines as $med)
                    <a
                        href="{{ route('frontend.medicines.show', $med->slug) }}"
                        class="block rounded-xl border border-border bg-white p-4 transition hover:border-brand-primary/30 hover:shadow-sm"
                    >
                        <h3 class="text-sm font-semibold leading-tight text-text">{{ $med->name }}</h3>
                        @php
                            $mrp = $med->mrpPrice();
                        @endphp
                        @if ($med->strength || $mrp)
                            <div class="mt-2.5 flex flex-wrap items-center gap-1.5 text-xs">
                                @if ($med->strength)
                                    <span class="rounded-full bg-surface px-2.5 py-0.5 text-text-muted">{{ $med->strength }}</span>
                                @endif
                                @if ($mrp)
                                    <span class="rounded-full bg-surface px-2.5 py-0.5 text-text-muted">
                                        @if ($mrp->price_npr !== null){{ __('Rs') }} {{ number_format((float) $mrp->price_npr, 2) }}@endif
                                        @if ($mrp->unit) / {{ $mrp->unit->name }}@endif
                                    </span>
                                @endif
                            </div>
                        @endif
                        @if ($med->company)
                            <p class="mt-3 text-xs text-text-muted">
                                {{ __('by') }} <span class="font-medium text-text">{{ $med->company->name }}</span>
                            </p>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
