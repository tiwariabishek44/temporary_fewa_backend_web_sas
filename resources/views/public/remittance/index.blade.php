@extends('layouts.public')

@section('title', __('remittance.public_title'))

@php
    use Illuminate\Support\Facades\Storage;

    $locale = app()->getLocale();
    $isNe   = $locale === 'ne';

    // Page-header content (keyed by page-scope field key).
    $pc = $pageCustom ?? [];

    /** Pick the current-locale value for a base key, falling back to the other. */
    $pcLocale = function (string $base) use ($pc, $isNe): string {
        $primary = $isNe ? ($base.'_ne') : ($base.'_en');
        $fallback = $isNe ? ($base.'_en') : ($base.'_ne');
        $val = $pc[$primary] ?? null;
        if ($val === null || $val === '') {
            $val = $pc[$fallback] ?? null;
        }

        return (string) ($val ?? '');
    };

    $heroTitle    = $pcLocale('intro_title') ?: __('remittance.public_title');
    $heroSubtitle = $pcLocale('intro_subtitle');
    $heroAddress  = $pcLocale('address');
    $heroDescription = $pcLocale('description');
    $footerNote   = $pcLocale('note');

    /** Resolve an entry's display name for the current locale. */
    $entryName = function (array $cf) use ($isNe): string {
        $primary = $isNe ? ($cf['name_ne'] ?? null) : ($cf['name_en'] ?? null);
        $fallback = $isNe ? ($cf['name_en'] ?? null) : ($cf['name_ne'] ?? null);
        return (string) (($primary !== null && $primary !== '') ? $primary : ($fallback ?? ''));
    };

    /** Resolve an entry's description for the current locale. */
    $entryDescription = function (array $cf) use ($isNe): string {
        $primary = $isNe ? ($cf['description_ne'] ?? null) : ($cf['description_en'] ?? null);
        $fallback = $isNe ? ($cf['description_en'] ?? null) : ($cf['description_ne'] ?? null);
        return (string) (($primary !== null && $primary !== '') ? $primary : ($fallback ?? ''));
    };
@endphp

@section('content')

{{-- Page header — page singleton content --}}
<section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
    <div class="mx-auto max-w-7xl">
        <h1 class="font-display text-3xl font-bold tracking-tight text-text sm:text-4xl">{{ $heroTitle }}</h1>
        @if ($heroSubtitle !== '')
            <p class="mt-2 text-base text-text-muted">{{ $heroSubtitle }}</p>
        @endif
        @if ($heroAddress !== '')
            <p class="mt-2 inline-flex items-center gap-1.5 text-sm text-text-muted">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 11-6 0 3 3 0 016 0z"/>
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1115 0z"/>
                </svg>
                {{ $heroAddress }}
            </p>
        @endif
    </div>
</section>

{{-- Provider grid --}}
<section class="bg-surface px-4 py-8 sm:px-6 sm:py-10 lg:px-8 lg:py-14">
    <div class="mx-auto max-w-7xl">
        @if ($heroDescription !== '')
            <p class="mx-auto mb-8 max-w-3xl text-center text-sm leading-relaxed text-text-muted sm:text-base">{{ $heroDescription }}</p>
        @endif

        @if ($entries->isEmpty())
            {{-- Empty state --}}
            <div class="rounded-2xl border border-dashed border-border bg-white p-12 text-center sm:p-16">
                <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-brand-primary/10">
                    <svg class="h-7 w-7 text-brand-primary" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0115.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 013 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 00-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 01-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 003 15h-.75M15 10.5a3 3 0 11-6 0 3 3 0 016 0zm3 0h.008v.008H18V10.5zm-12 0h.008v.008H6V10.5z"/>
                    </svg>
                </div>
                <h2 class="mt-4 text-xl font-bold text-text">{{ __('remittance.public_empty_title') }}</h2>
                <p class="mt-2 text-sm text-text-muted">{{ __('remittance.public_empty_body') }}</p>
            </div>
        @else
            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($entries as $entry)
                    @php
                        $cf = $entry->custom_fields ?? [];
                        $name = $entryName($cf);
                        $desc = $entryDescription($cf);
                        $badgeColor = $cf['badge_color'] ?? '#6B7280';
                        $badgeShort = $cf['badge_short_name'] ?? '';
                        $logoPath = $cf['logo'] ?? null;
                        $website = $cf['website'] ?? null;
                    @endphp
                    <article class="flex flex-col overflow-hidden rounded-2xl border border-border bg-white shadow-sm transition-shadow duration-150 hover:shadow-md">
                        {{-- Card header: logo image or colour badge --}}
                        <div class="flex items-center gap-3 border-b border-border bg-surface/60 px-5 py-4">
                            @if (is_string($logoPath) && $logoPath !== '')
                                <img src="{{ Storage::disk('public')->url($logoPath) }}"
                                     alt="{{ $name }}"
                                     class="h-12 w-12 shrink-0 rounded object-contain bg-white" />
                            @elseif ($badgeShort !== '')
                                <span class="inline-flex shrink-0 items-center rounded px-2.5 py-1 text-xs font-bold uppercase tracking-wide text-white"
                                      style="background-color: {{ $badgeColor }};">{{ $badgeShort }}</span>
                            @else
                                <span class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded text-base font-bold text-white"
                                      style="background-color: {{ $badgeColor }};">{{ mb_substr($name, 0, 1) }}</span>
                            @endif
                            <h3 class="text-base font-semibold text-text">{{ $name }}</h3>
                        </div>

                        {{-- Card body --}}
                        <div class="flex flex-1 flex-col gap-3 px-5 py-4">
                            @if ($desc !== '')
                                <p class="text-sm leading-relaxed text-text-muted break-words">{{ $desc }}</p>
                            @endif

                            @if (is_string($website) && $website !== '')
                                <a href="{{ $website }}" target="_blank" rel="noopener noreferrer"
                                   class="mt-auto inline-flex items-center gap-1.5 text-sm font-semibold text-brand-primary hover:underline">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 003 8.25v10.5A2.25 2.25 0 005.25 21h10.5A2.25 2.25 0 0018 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25"/>
                                    </svg>
                                    {{ $website }}
                                </a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            {{-- Footer note from the page singleton --}}
            @if ($footerNote !== '')
                <div class="mx-auto mt-10 max-w-3xl rounded-xl border border-border bg-white px-5 py-4 text-sm leading-relaxed text-text-muted">
                    {{ $footerNote }}
                </div>
            @endif
        @endif
    </div>
</section>

@endsection
