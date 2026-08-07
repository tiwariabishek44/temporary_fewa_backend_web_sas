@extends('layouts.public')

@section('title', $medicine->name . ($medicine->strength ? ' ' . $medicine->strength : ''))

@section('meta')
<meta name="description" content="{{ strip_tags(
    $medicine->description
        ?? ($medicine->generic?->description ?? '')
        ?? ($medicine->name . ' — ' . ($medicine->company?->name ?? ''))
) }}">
@endsection

@section('content')
<div class="mx-auto max-w-4xl px-4 py-10 space-y-6">
    {{-- Breadcrumb --}}
    <nav class="text-sm text-text-muted flex items-center gap-1.5 flex-wrap">
        <a href="{{ route('frontend.medicines.index') }}" class="hover:text-brand-primary">{{ __('medicines.title') }}</a>
        <span>/</span>
        <span class="text-text">{{ $medicine->name }}</span>
    </nav>

    {{-- Header --}}
    <div>
        <h1 class="text-2xl font-semibold text-text">{{ $medicine->name }}</h1>
        @if ($medicine->strength)
            <p class="text-lg text-text-muted mt-1">{{ $medicine->strength }}</p>
        @endif
    </div>

    {{-- Tier prices. The old Form + Pack Size chips retired: a brand's unit and
         pack quantity are per-tier facts and now live on each price row. --}}
    @php
        $prices = $medicine->prices->sortBy(fn ($p) => $p->tier?->sort_order ?? 99);
    @endphp
    @if ($prices->isNotEmpty())
        <div class="rounded-xl border border-border bg-white p-5">
            <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-text-muted">{{ __('Prices') }}</h2>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border text-sm">
                    <thead class="text-xs uppercase tracking-wide text-text-muted">
                        <tr>
                            <th class="py-2 pr-4 text-left">{{ __('Tier') }}</th>
                            <th class="py-2 pr-4 text-left">{{ __('Unit') }}</th>
                            <th class="py-2 pr-4 text-right">{{ __('Qty') }}</th>
                            <th class="py-2 pr-4 text-right">{{ __('Price') }}</th>
                            <th class="py-2 text-right">{{ __('Per unit') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @foreach ($prices as $price)
                            <tr>
                                <td class="py-2 pr-4 text-text">{{ $price->tier?->label }}</td>
                                <td class="py-2 pr-4 text-text-muted">{{ $price->unit?->name ?? '—' }}</td>
                                <td class="py-2 pr-4 text-right text-text-muted">{{ $price->qty ?? '—' }}</td>
                                <td class="py-2 pr-4 text-right text-text">
                                    @if ($price->price_npr !== null){{ __('Rs') }} {{ number_format((float) $price->price_npr, 2) }}@else — @endif
                                </td>
                                <td class="py-2 text-right text-text-muted">
                                    @php
                                        $perUnit = $price->pricePerBaseUnit();
                                    @endphp
                                    @if ($perUnit !== null){{ __('Rs') }} {{ number_format($perUnit, 2) }}@else — @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($medicine->description)
        <div class="rounded-xl border border-border bg-white p-5">
            <p class="text-sm text-text leading-relaxed">{{ $medicine->description }}</p>
        </div>
    @endif

    {{-- "Who stocks this?" (§9). $showSuppliers is the SAME §7.3 flag
         (`supplier_directory`) that gates the page this links to, so the CTA can
         never advertise a 404 to an anonymous visitor. --}}
    @if ($showSuppliers)
        <div class="mb-6">
            <a href="{{ route('frontend.medicines.suppliers', $medicine->slug) }}"
               class="inline-flex items-center rounded-lg border border-border px-4 py-2 text-sm font-medium text-brand-primary hover:bg-surface"
               data-suppliers-link>
                {{ __('medicines.public.who_stocks_this') }}
            </a>
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        {{-- Company card --}}
        @if ($medicine->company)
            <div class="rounded-xl border border-border bg-white p-5 space-y-2">
                <h2 class="text-sm font-semibold text-text-muted uppercase tracking-wide">{{ __('Manufactured by') }}</h2>
                <a
                    href="{{ route('frontend.medicines.company', $medicine->company->slug) }}"
                    class="text-base font-semibold text-brand-primary hover:underline"
                >{{ $medicine->company->name }}</a>
                @if ($medicine->company->country)
                    <p class="text-xs text-text-muted">{{ $medicine->company->country }}</p>
                @endif
            </div>
        @endif

        {{-- Generic card --}}
        @if ($medicine->generic)
            <div class="rounded-xl border border-border bg-white p-5 space-y-2">
                <h2 class="text-sm font-semibold text-text-muted uppercase tracking-wide">{{ __('Generic') }}</h2>
                <a
                    href="{{ route('frontend.medicines.generic', $medicine->generic->slug) }}"
                    class="text-base font-semibold text-brand-primary hover:underline"
                >{{ $medicine->generic->name }}</a>
                @if ($medicine->generic->primaryTherapeutic)
                    <p class="text-xs text-text-muted">{{ $medicine->generic->primaryTherapeutic->name }}</p>
                @endif
            </div>
        @endif
    </div>

    {{-- Clinical info from generic --}}
    @if ($medicine->generic)
        @php $g = $medicine->generic; @endphp
        @if ($g->adult_dose || $g->child_dose || $g->renal_dose || $g->side_effects || $g->precautions || $g->administration || $g->mode_of_action)
            <div class="rounded-xl border border-border bg-white divide-y divide-border">
                <div class="px-5 py-3">
                    <h2 class="text-sm font-semibold text-text">{{ __('Clinical information') }}</h2>
                </div>

                @foreach ([
                    'adult_dose'     => __('Adult dose'),
                    'child_dose'     => __('Child dose'),
                    'renal_dose'     => __('Renal dose'),
                    'administration' => __('Administration'),
                    'mode_of_action' => __('Mode of action'),
                    'side_effects'   => __('Side effects'),
                    'precautions'    => __('Precautions'),
                ] as $field => $label)
                    @if ($g->$field)
                        <div class="px-5 py-3 flex gap-4 text-sm">
                            <span class="w-36 flex-shrink-0 font-medium text-text-muted">{{ $label }}</span>
                            <span class="text-text">{{ $g->$field }}</span>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif
    @endif
</div>
@endsection
