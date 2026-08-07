{{--
    /medicines/{slug}/suppliers (spec §9) — who stocks this brand.

    TWO INDEPENDENT §7.3 GATES REACH THIS PAGE:
      1. `supplier_directory` — route middleware. If off for this viewer, the
         request 404s and this file never renders.
      2. `supplier_phone_requires_login` — SupplierDirectoryService drops the phone
         from each SupplierEntry before it ever gets here. That is why this view
         has no "should I show the phone?" condition: it cannot show what it was
         not given. $contactsRequireLogin exists only to explain the absence
         honestly, so a visitor is told to log in rather than left thinking no
         supplier has a phone.

    NO ALPINE: the public layout ships only @vite(app.js); Alpine arrives via
    Livewire and this page renders none. Plain links throughout.
--}}
@extends('layouts.public')

@section('title', __('medicines.public.suppliers_title', ['name' => $medicine->name]))

@section('content')
<div class="mx-auto max-w-4xl px-4 py-10">
    <nav class="mb-4 flex flex-wrap items-center gap-1.5 text-sm text-text-muted">
        <a href="{{ route('frontend.medicines.index') }}" class="hover:text-brand-primary">{{ __('medicines.title') }}</a>
        <span>/</span>
        <a href="{{ route('frontend.medicines.show', $medicine->slug) }}" class="hover:text-brand-primary">{{ $medicine->name }}</a>
        <span>/</span>
        <span class="text-text">{{ __('medicines.public.suppliers') }}</span>
    </nav>

    <h1 class="text-2xl font-semibold text-text">{{ __('medicines.public.suppliers_title', ['name' => $medicine->name]) }}</h1>
    @if ($medicine->generic)
        <p class="mt-1 text-sm text-text-muted">{{ $medicine->generic->name }}</p>
    @endif

    @if ($contactsRequireLogin)
        <div class="mt-6 rounded-lg border border-border bg-surface px-4 py-3 text-sm text-text-muted"
             data-contacts-require-login>
            {{ __('medicines.public.contacts_require_login') }}
        </div>
    @endif

    @if (empty($suppliers))
        <p class="py-12 text-center text-text-muted">{{ __('medicines.public.no_suppliers') }}</p>
    @else
        <ul class="mt-6 space-y-3" data-supplier-list>
            @foreach ($suppliers as $supplier)
                <li class="rounded-xl border border-border bg-white p-4 shadow-sm" data-supplier-row>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 class="text-base font-semibold leading-tight text-text">{{ $supplier->name }}</h2>
                            <p class="mt-0.5 flex flex-wrap items-center gap-1.5 text-xs text-text-muted">
                                @if ($supplier->categoryLabel)
                                    <span class="rounded-full bg-surface px-2.5 py-0.5">{{ $supplier->categoryLabel }}</span>
                                @endif
                                @if ($supplier->location)
                                    <span>{{ $supplier->location }}</span>
                                @endif
                            </p>
                        </div>

                        @if ($supplier->ownPriceNpr !== null)
                            <span class="rounded-full bg-brand-primary/10 px-2.5 py-0.5 text-xs text-brand-primary">
                                {{ __('medicines.public.rs') }} {{ number_format((float) $supplier->ownPriceNpr, 2) }}
                                @if ($supplier->ownPriceTierLabel)
                                    <span class="opacity-70">/ {{ $supplier->ownPriceTierLabel }}</span>
                                @endif
                            </span>
                        @endif
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-3 text-sm">
                        {{-- The phone is present ONLY when the service decided this
                             viewer may have it. There is no @if on the flag here —
                             null means "not given", and the banner above already
                             explains why. --}}
                        @if ($supplier->phone !== null)
                            <a href="tel:{{ $supplier->phone }}"
                               class="font-medium text-brand-primary hover:underline"
                               data-supplier-phone>{{ $supplier->phone }}</a>
                        @endif

                        {{-- §7.4 — the communication matrix decides whether the
                             VIEWER's own business may open a chat with this
                             supplier. Anonymous viewers and users without an
                             approved listing never see it. --}}
                        @if ($supplier->canMessage)
                            <span class="rounded-full border border-border px-2.5 py-0.5 text-xs text-text-muted"
                                  data-supplier-can-message>
                                {{ __('medicines.public.contact_supplier') }}
                            </span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>

        <div class="mt-8">
            {{ $paginator->links() }}
        </div>
    @endif
</div>
@endsection
