{{--
    The public medicine glossary — /medicines/definitions.

    TWO TRAPS THIS FILE IS BUILT AROUND. Read before editing.

    1. NO ALPINE.JS ON PUBLIC PAGES. The public layout ships only @vite(app.js);
       Alpine boots via Livewire and this page renders none. `x-data` / `x-show`
       would parse fine and do NOTHING — the accordion would render permanently
       collapsed with no error anywhere. The accordion below is therefore pure
       CSS: native <details>/<summary>. It works with JS disabled, it prints, and
       Ctrl+F finds collapsed text in Chrome.

    2. @push('head') FROM THE BODY IS SILENTLY DROPPED. The head stack flushes
       inside <head>, BEFORE the body renders. The <style> block below is
       therefore INLINE IN THE BODY (valid, and what the news-ticker had to learn
       the hard way). Do not "tidy" it into @push('head') — it will vanish and
       the chevrons will stop rotating with no error.
--}}
@extends('layouts.public')

@section('title', __('medicines.definitions.page_title'))

@php
    $prose = $prose ?? [];
    $hasTerms = $ladder->isNotEmpty() || $otherWords->isNotEmpty() || $medicalDetails->isNotEmpty();

    // The closing section's example is a written chain:
    //   "Gastrointestinal system > Drugs for Constipation > … > a branded packet"
    // Render it as connected chips rather than a sentence — it is a diagram that
    // happens to be stored as a string.
    $chainSteps = collect(explode('>', rtrim((string) ($prose['closing']['example'] ?? ''), '. ')))
        ->map(fn (string $s): string => trim($s))
        ->filter()
        ->values();
@endphp

@section('content')
    {{-- Accordion chrome. Inline in the BODY on purpose — see the file header. --}}
    <style>
        .def-term > summary { list-style: none; cursor: pointer; }
        .def-term > summary::-webkit-details-marker { display: none; }
        .def-term > summary::marker { content: ''; }
        .def-term > summary:focus-visible { outline: 2px solid var(--color-brand-primary, #2563eb); outline-offset: 2px; }
        .def-chevron { transition: transform .2s ease; }
        .def-term[open] > summary .def-chevron { transform: rotate(45deg); }
        .def-term[open] > summary { border-bottom-left-radius: 0; border-bottom-right-radius: 0; }
        @media print {
            .def-term > summary .def-chevron { display: none; }
            .def-term > .def-body { display: block !important; }
        }
    </style>

    <div data-medicine-glossary>
        {{-- ── Hero ─────────────────────────────────────────────────────────── --}}
        <section class="relative overflow-hidden bg-surface px-4 pb-10 pt-12 sm:px-6 sm:pb-12 sm:pt-16 lg:px-8">
            <div class="pointer-events-none absolute right-0 top-0 h-80 w-80 translate-x-1/3 -translate-y-1/3 rounded-full bg-brand-primary/5 blur-3xl"></div>

            <div class="relative mx-auto max-w-4xl">
                <p class="text-sm font-semibold uppercase tracking-wider text-brand-primary">
                    {{ __('medicines.definitions.page_title') }}
                </p>
                <h1 class="mt-3 font-display text-3xl font-bold leading-tight text-text sm:text-4xl">
                    {{ __('medicines.definitions.heading') }}
                </h1>
                <p class="mt-4 max-w-2xl text-base leading-relaxed text-text-muted sm:text-lg">
                    {{ __('medicines.definitions.subheading') }}
                </p>

                {{-- The source's own intro ("about this guide") + its Generic-vs-Brand
                     callout. Prose lives in terminology.json, not in `definitions`
                     (whose group enum admits only term groups) — losing it would
                     turn a guide into a table. --}}
                @if (($prose['intro']['explanation'] ?? '') !== '')
                    <div class="mt-8 rounded-2xl border border-border bg-white p-6 shadow-lg shadow-slate-900/5 sm:p-7">
                        <p class="text-base leading-relaxed text-text">{{ $prose['intro']['explanation'] }}</p>

                        @if (($prose['intro']['example'] ?? '') !== '')
                            <div class="mt-5 border-l-2 border-brand-primary/40 pl-4">
                                <p class="text-xs font-semibold uppercase tracking-wider text-brand-primary">
                                    {{ __('medicines.definitions.example') }}
                                </p>
                                <p class="mt-1 font-display text-lg font-semibold text-text">{{ $prose['intro']['example'] }}</p>
                                @if (($prose['intro']['example_explained'] ?? '') !== '')
                                    <p class="mt-2 text-sm leading-relaxed text-text-muted">{{ $prose['intro']['example_explained'] }}</p>
                                @endif
                            </div>
                        @endif
                    </div>
                @endif

                {{-- On this page — plain anchors, no JS. --}}
                @if ($hasTerms)
                    <nav class="mt-8" aria-label="{{ __('medicines.definitions.on_this_page') }}">
                        <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">
                            {{ __('medicines.definitions.on_this_page') }}
                        </p>
                        <ul class="mt-3 flex flex-wrap gap-2">
                            @if ($ladder->isNotEmpty())
                                <li>
                                    <a href="#the-ladder" class="inline-flex items-center gap-2 rounded-full border border-border bg-white px-4 py-2 text-sm font-medium text-text transition hover:border-brand-primary hover:text-brand-primary">
                                        <span class="text-text-muted">1</span>{{ __('medicines.definitions.ladder_heading') }}
                                    </a>
                                </li>
                            @endif
                            @if ($otherWords->isNotEmpty())
                                <li>
                                    <a href="#other-words" class="inline-flex items-center gap-2 rounded-full border border-border bg-white px-4 py-2 text-sm font-medium text-text transition hover:border-brand-primary hover:text-brand-primary">
                                        <span class="text-text-muted">2</span>{{ __('medicines.definitions.other_words_heading') }}
                                    </a>
                                </li>
                            @endif
                            @if ($medicalDetails->isNotEmpty())
                                <li>
                                    <a href="#medical-details" class="inline-flex items-center gap-2 rounded-full border border-border bg-white px-4 py-2 text-sm font-medium text-text transition hover:border-brand-primary hover:text-brand-primary">
                                        <span class="text-text-muted">3</span>{{ __('medicines.definitions.medical_details_heading') }}
                                    </a>
                                </li>
                            @endif
                        </ul>
                    </nav>
                @endif
            </div>
        </section>

        @if (! $hasTerms)
            {{-- Nothing seeded (data file missing, or the import never ran). --}}
            <section class="bg-surface px-4 pb-20 sm:px-6 lg:px-8">
                <div class="mx-auto w-full max-w-md rounded-[2rem] border-2 border-dashed border-border p-10 text-center">
                    <svg class="mx-auto h-16 w-16 text-text-muted/50" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                    </svg>
                    <h2 class="mt-6 font-display text-2xl font-bold text-text">{{ __('medicines.definitions.empty_title') }}</h2>
                    <p class="mt-3 text-base text-text-muted">{{ __('medicines.definitions.empty_body') }}</p>
                </div>
            </section>
        @else
            {{-- ── 1. The ladder ─────────────────────────────────────────────
                 Rendered as an ORDERED CHAIN, not an accordion. The five levels
                 teach one idea (System → Subsystem → Therapeutic class → Generic
                 → Brand); collapsing them would hide the very thing they exist to
                 show. The two reference groups below ARE accordions, because they
                 are looked up, not read through. --}}
            @if ($ladder->isNotEmpty())
                <section id="the-ladder" class="scroll-mt-24 bg-surface px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
                    <div class="mx-auto max-w-4xl">
                        <h2 class="font-display text-2xl font-bold text-text sm:text-3xl">
                            {{ __('medicines.definitions.ladder_heading') }}
                        </h2>

                        @if (($prose['ladder_lead'] ?? '') !== '')
                            <p class="mt-3 max-w-3xl text-base leading-relaxed text-text-muted">{{ $prose['ladder_lead'] }}</p>
                        @endif

                        <ol class="mt-8 space-y-0">
                            @foreach ($ladder as $step)
                                @php
                                    // localized*(), never ->name/->example: those are the raw JSON
                                    // bases now. Falls back to English wherever the Nepali is
                                    // missing — see the model's docblock.
                                    $stepExample = $step->localizedExample();
                                    $stepExampleExplained = $step->localizedExampleExplained();
                                @endphp
                                <li class="relative pb-8 pl-14 last:pb-0" data-glossary-term data-glossary-group="ladder">
                                    {{-- Connector: runs from under this badge to the next one. --}}
                                    @unless ($loop->last)
                                        <span class="absolute left-[1.3rem] top-11 bottom-0 w-px bg-border" aria-hidden="true"></span>
                                    @endunless

                                    <span class="absolute left-0 top-0 flex h-11 w-11 items-center justify-center rounded-full bg-brand-primary font-display text-lg font-bold text-white shadow-md shadow-brand-primary/25">
                                        {{ $step->level ?? $loop->iteration }}
                                    </span>

                                    <div class="rounded-2xl border border-border bg-white p-6 shadow-lg shadow-slate-900/5">
                                        <p class="text-xs font-semibold uppercase tracking-wider text-brand-primary">
                                            {{ __('medicines.definitions.level', ['level' => $step->level ?? $loop->iteration]) }}
                                        </p>
                                        <h3 class="mt-1 font-display text-xl font-bold text-text">{{ $step->localizedName() }}</h3>
                                        <p class="mt-3 text-base leading-relaxed text-text">{{ $step->localizedExplanation() }}</p>

                                        @if ($stepExample)
                                            <div class="mt-5 rounded-xl bg-surface p-4">
                                                <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">
                                                    {{ __('medicines.definitions.example') }}
                                                </p>
                                                <p class="mt-1 font-semibold text-text">{{ $stepExample }}</p>

                                                @if ($stepExampleExplained)
                                                    <p class="mt-3 text-xs font-semibold uppercase tracking-wider text-text-muted">
                                                        {{ __('medicines.definitions.example_explained') }}
                                                    </p>
                                                    <p class="mt-1 text-sm leading-relaxed text-text-muted">{{ $stepExampleExplained }}</p>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </section>
            @endif

            {{-- ── 2. Other important words ──────────────────────────────────── --}}
            @if ($otherWords->isNotEmpty())
                <section id="other-words" class="scroll-mt-24 bg-surface px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
                    <div class="mx-auto max-w-4xl">
                        <h2 class="font-display text-2xl font-bold text-text sm:text-3xl">
                            {{ __('medicines.definitions.other_words_heading') }}
                        </h2>
                        <p class="mt-2 text-sm text-text-muted">{{ __('medicines.definitions.expand_hint') }}</p>

                        <div class="mt-6 space-y-3">
                            @foreach ($otherWords as $term)
                                <x-medicines.definition-term :term="$term" />
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            {{-- ── 3. The medical details each medicine carries ──────────────── --}}
            @if ($medicalDetails->isNotEmpty())
                <section id="medical-details" class="scroll-mt-24 bg-surface px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
                    <div class="mx-auto max-w-4xl">
                        <h2 class="font-display text-2xl font-bold text-text sm:text-3xl">
                            {{ __('medicines.definitions.medical_details_heading') }}
                        </h2>

                        @if (($prose['medical_details_note'] ?? '') !== '')
                            <p class="mt-3 max-w-3xl text-base leading-relaxed text-text-muted">{{ $prose['medical_details_note'] }}</p>
                        @endif

                        <div class="mt-6 space-y-3">
                            @foreach ($medicalDetails as $term)
                                <x-medicines.definition-term :term="$term" />
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif

            {{-- ── Closing: how the words relate to each other ───────────────── --}}
            @if (($prose['closing']['explanation'] ?? '') !== '')
                <section class="bg-surface px-4 pb-16 pt-6 sm:px-6 sm:pb-20 lg:px-8">
                    <div class="mx-auto max-w-4xl overflow-hidden rounded-[2rem] border border-border bg-white p-7 shadow-lg shadow-slate-900/5 sm:p-9">
                        <h2 class="font-display text-2xl font-bold text-text">
                            {{ __('medicines.definitions.closing_heading') }}
                        </h2>
                        <p class="mt-4 text-base leading-relaxed text-text">{{ $prose['closing']['explanation'] }}</p>

                        @if ($chainSteps->isNotEmpty())
                            {{-- The stored example IS a diagram — render it as one. --}}
                            <ol class="mt-7 flex flex-wrap items-center gap-x-2 gap-y-3">
                                @foreach ($chainSteps as $stepLabel)
                                    <li class="flex items-center gap-2">
                                        <span class="rounded-full bg-brand-primary/10 px-3.5 py-1.5 text-sm font-semibold text-brand-primary">
                                            {{ $stepLabel }}
                                        </span>
                                        @unless ($loop->last)
                                            <svg class="h-4 w-4 shrink-0 text-text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                            </svg>
                                        @endunless
                                    </li>
                                @endforeach
                            </ol>
                        @endif

                        @if (($prose['closing']['example_explained'] ?? '') !== '')
                            <p class="mt-6 text-sm leading-relaxed text-text-muted">{{ $prose['closing']['example_explained'] }}</p>
                        @endif
                    </div>
                </section>
            @endif
        @endif
    </div>
@endsection
